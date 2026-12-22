<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Booking;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\FolioItem;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\ManagementAlert;
use App\Models\NightAudit;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use App\Services\AlertesDeGestion;
use App\Services\BankReconciliation;
use App\Services\FixedAssetRegister;
use App\Services\LedgerPostingService;
use App\Services\LedgerService;
use App\Services\NightAuditService;
use App\Services\PosInvoiceNumberService;
use App\Services\TaxationService;
use App\Support\TenantModules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Passerelle interne protégée (jeton d'orchestration) permettant au générateur
 * de démonstration de wetchah_erp d'exécuter les vrais services métier :
 * facturation, comptabilisation SYSCOHADA, clôtures journalières, rapprochement
 * bancaire, immobilisations, alertes de gestion, médias et purge tracée.
 */
class DemoBridgeController extends Controller
{
    public function finalize(
        Request $request,
        TaxationService $taxation,
        LedgerService $ledger,
        LedgerPostingService $posting,
        NightAuditService $nightAudit,
        FixedAssetRegister $assetRegister,
        BankReconciliation $bankReconciliation,
    ): JsonResponse {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'phase' => ['nullable', 'in:all,invoices,ledger,extras'],
            'invoice_limit' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'backfill_invoices' => ['boolean'],
            'post_ledger' => ['boolean'],
            'close_night_audits' => ['boolean'],
            'evaluate_alerts' => ['boolean'],
            'seed_bank_and_assets' => ['boolean'],
        ]);

        $phase = (string) ($data['phase'] ?? 'all');
        $invoiceLimit = isset($data['invoice_limit']) ? (int) $data['invoice_limit'] : null;

        $start = CarbonImmutable::parse($data['start_date'])->startOfDay();
        $today = CarbonImmutable::today();
        $end = CarbonImmutable::parse($data['end_date'])->startOfDay();
        if ($end->greaterThan($today)) {
            $end = $today;
        }

        $created = [
            'invoices' => [],
            'invoice_items' => [],
            'journal_entries' => [],
            'journal_entry_lines' => [],
            'night_audits' => [],
            'fixed_assets' => [],
            'bank_statements' => [],
            'management_alerts' => [],
        ];

        $invoiceCountBefore = Invoice::query()->max('id') ?? 0;
        $entryMaxBefore = Schema::hasTable('journal_entries') ? (int) (JournalEntry::query()->max('id') ?? 0) : 0;
        $auditMaxBefore = Schema::hasTable('night_audits') ? (int) (NightAudit::query()->max('id') ?? 0) : 0;
        $remainingInvoices = 0;

        if (in_array($phase, ['all', 'invoices'], true) && $request->boolean('backfill_invoices', true)) {
            $backfilled = $this->backfillDemoInvoices($taxation, $today, $invoiceLimit);
            $created['invoices'] = $backfilled['invoices'];
            $created['invoice_items'] = $backfilled['invoice_items'];
            $remainingInvoices = $backfilled['remaining'];
        }

        $ledgerRequested = $request->has('post_ledger')
            ? $request->boolean('post_ledger')
            : TenantModules::has('ledger');

        $ledgerAllowed = $ledgerRequested
            && Schema::hasTable('journal_entries')
            && Journal::query()->exists()
            && Account::query()->exists();

        if ($ledgerAllowed && in_array($phase, ['all', 'ledger'], true)) {
            $this->postChronologicalLedger(
                $start,
                $end,
                $today,
                $request->boolean('close_night_audits', true),
                $posting,
                $nightAudit
            );

            $created['journal_entries'] = JournalEntry::query()
                ->where('id', '>', $entryMaxBefore)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach (array_chunk($created['journal_entries'], 1000) as $chunkIds) {
                $lineIds = JournalEntryLine::query()
                    ->whereIn('journal_entry_id', $chunkIds)
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                array_push($created['journal_entry_lines'], ...$lineIds);
            }

            $created['night_audits'] = NightAudit::query()
                ->where('id', '>', $auditMaxBefore)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        if ($ledgerAllowed && in_array($phase, ['all', 'extras'], true) && $request->boolean('seed_bank_and_assets', true)) {
            $extras = $this->seedFixedAssetsAndBankStatement($start, $end, $ledger, $assetRegister, $bankReconciliation);
            $created['fixed_assets'] = $extras['fixed_assets'];
            $created['bank_statements'] = $extras['bank_statements'];

            $extraEntries = JournalEntry::query()
                ->where('id', '>', $entryMaxBefore)
                ->whereNotIn('id', $created['journal_entries'])
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if ($extraEntries !== []) {
                array_push($created['journal_entries'], ...$extraEntries);
                $extraLineIds = JournalEntryLine::query()
                    ->whereIn('journal_entry_id', $extraEntries)
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                array_push($created['journal_entry_lines'], ...$extraLineIds);
            }
        }

        if (in_array($phase, ['all', 'extras'], true) && $request->boolean('evaluate_alerts', true) && Schema::hasTable('management_alerts')) {
            $alertMaxBefore = (int) (ManagementAlert::query()->max('id') ?? 0);
            try {
                app(AlertesDeGestion::class)->constater($today);
            } catch (\Throwable) {
                // Les alertes restent optionnelles si le budget n'est pas encore saisi.
            }
            $created['management_alerts'] = ManagementAlert::query()
                ->where('id', '>', $alertMaxBefore)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return response()->json([
            'ok' => true,
            'created' => $created,
            'stats' => [
                'invoices' => count($created['invoices']),
                'remaining_invoices' => $remainingInvoices,
                'journal_entries' => count($created['journal_entries']),
                'night_audits' => count($created['night_audits']),
                'fixed_assets' => count($created['fixed_assets']),
                'bank_statements' => count($created['bank_statements']),
                'management_alerts' => count($created['management_alerts']),
                'invoice_cursor_after' => max($invoiceCountBefore, (int) (Invoice::query()->max('id') ?? 0)),
            ],
        ]);
    }

    public function uploadAsset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'content_base64' => ['required', 'string'],
        ]);

        $bytes = base64_decode($validated['content_base64'], true);
        if ($bytes === false || $bytes === '') {
            return response()->json(['ok' => false, 'message' => 'Contenu base64 invalide.'], 422);
        }

        $relativePath = 'demo/'.basename($validated['filename']);
        Storage::disk('public')->put($relativePath, $bytes);

        return response()->json([
            'ok' => true,
            'path' => $relativePath,
        ]);
    }

    public function purge(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $data = $request->validate([
            'journal_entry_ids' => ['array'],
            'journal_entry_ids.*' => ['integer'],
            'night_audit_ids' => ['array'],
            'night_audit_ids.*' => ['integer'],
            'fixed_asset_ids' => ['array'],
            'fixed_asset_ids.*' => ['integer'],
            'bank_statement_ids' => ['array'],
            'bank_statement_ids.*' => ['integer'],
            'management_alert_ids' => ['array'],
            'management_alert_ids.*' => ['integer'],
            'clean_demo_assets' => ['boolean'],
        ]);

        $deleted = [
            'bank_statements' => 0,
            'fixed_assets' => 0,
            'journal_entry_lines' => 0,
            'journal_entries' => 0,
            'night_audits' => 0,
            'management_alerts' => 0,
            'assets' => 0,
        ];

        DB::transaction(function () use ($data, &$deleted) {
            $statementIds = array_values(array_unique(array_filter(array_map('intval', $data['bank_statement_ids'] ?? []))));
            $entryIds = array_values(array_unique(array_filter(array_map('intval', $data['journal_entry_ids'] ?? []))));
            $assetIds = array_values(array_unique(array_filter(array_map('intval', $data['fixed_asset_ids'] ?? []))));
            $auditIds = array_values(array_unique(array_filter(array_map('intval', $data['night_audit_ids'] ?? []))));
            $alertIds = array_values(array_unique(array_filter(array_map('intval', $data['management_alert_ids'] ?? []))));

            // 1. Rapprochements bancaires & relevés
            if (Schema::hasTable('bank_statements')) {
                $demoStatementIds = BankStatement::query()
                    ->where(fn ($q) => $q->whereIn('id', $statementIds)->orWhere('reference', 'like', 'DEMO-%'))
                    ->pluck('id')
                    ->all();
                if ($demoStatementIds !== []) {
                    $lineIds = BankStatementLine::query()->whereIn('bank_statement_id', $demoStatementIds)->pluck('id')->all();
                    if ($lineIds !== [] && Schema::hasTable('bank_reconciliation_events')) {
                        DB::table('bank_reconciliation_events')->whereIn('bank_statement_line_id', $lineIds)->delete();
                    }
                    DB::table('bank_statement_lines')->whereIn('bank_statement_id', $demoStatementIds)->delete();
                    $deleted['bank_statements'] = DB::table('bank_statements')->whereIn('id', $demoStatementIds)->delete();
                }
            }

            // 2. Immobilisations (avant les lignes d'écriture dont elles dépendent en restrict)
            if (Schema::hasTable('fixed_assets')) {
                $deleted['fixed_assets'] = DB::table('fixed_assets')
                    ->where(fn ($q) => $q->whereIn('id', $assetIds)->orWhere('reference', 'like', 'DEMO-%'))
                    ->delete();
            }

            // 3. Écritures comptables démo (en conservant intacts les garde-fous hors transaction de purge)
            if ($entryIds !== [] && Schema::hasTable('journal_entries')) {
                $safeEntryIds = $this->filterUnreferencedEntries($entryIds);
                if ($safeEntryIds !== []) {
                    $res = $this->deleteDemoJournalEntries($safeEntryIds);
                    $deleted['journal_entry_lines'] = $res['lines'];
                    $deleted['journal_entries'] = $res['entries'];
                }
            }

            // 4. Clôtures journalières démo
            if ($auditIds !== [] && Schema::hasTable('night_audits')) {
                $deleted['night_audits'] = DB::table('night_audits')->whereIn('id', $auditIds)->delete();
            }

            // 5. Alertes de gestion démo
            if ($alertIds !== [] && Schema::hasTable('management_alerts')) {
                $deleted['management_alerts'] = DB::table('management_alerts')->whereIn('id', $alertIds)->delete();
            }
        });

        if ($request->boolean('clean_demo_assets', true) && Storage::disk('public')->exists('demo')) {
            $files = Storage::disk('public')->files('demo');
            Storage::disk('public')->delete($files);
            $deleted['assets'] = count($files);
        }

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    /**
     * Crée les factures officielles manquantes pour les séjours de démonstration terminés.
     *
     * @return array{invoices: list<int>, invoice_items: list<int>, remaining: int}
     */
    private function backfillDemoInvoices(TaxationService $taxation, CarbonImmutable $today, ?int $limit = null): array
    {
        $createdInvoices = [];
        $createdItems = [];

        $query = Booking::query()
            ->where('booking_number', 'like', 'DEMO-%')
            ->whereIn('status', [BookingStatus::COMPLETED->value, BookingStatus::CHECKED_OUT->value])
            ->whereDoesntHave('invoice')
            ->with('folioItems')
            ->orderBy('check_out')
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        $bookings = $query->get();

        $nextSequencesByYear = [];

        foreach ($bookings as $booking) {
            $invoiceDate = CarbonImmutable::parse($booking->actual_check_out ?? $booking->check_out);
            if ($invoiceDate->greaterThan($today)) {
                $invoiceDate = $today;
            }
            $year = $invoiceDate->year;
            $hPrefix = app(PosInvoiceNumberService::class)->hebergementPrefix().$year.'-';
            if (! isset($nextSequencesByYear[$year])) {
                $existingNums = Invoice::withoutGlobalScopes()
                    ->where('invoice_number', 'like', $hPrefix.'%')
                    ->pluck('invoice_number');
                $maxSeq = 0;
                foreach ($existingNums as $num) {
                    $suf = substr((string) $num, strlen($hPrefix));
                    if (ctype_digit($suf)) {
                        $maxSeq = max($maxSeq, (int) $suf);
                    }
                }
                $nextSequencesByYear[$year] = $maxSeq + 1;
            }

            $invoiceNumber = $hPrefix.str_pad((string) $nextSequencesByYear[$year], 4, '0', STR_PAD_LEFT);
            $nextSequencesByYear[$year]++;

            $nightlyRate = max(0, (int) round(((int) $booking->total_room_amount) / max(1, (int) $booking->total_nights)));
            $items = [[
                'description' => "Hébergement — {$booking->total_nights} nuit(s) × ".number_format($nightlyRate / 100, 0, ',', ' ').' FCFA',
                'quantity' => $booking->total_nights,
                'unit_price' => $nightlyRate,
                'total_price' => (int) $booking->total_room_amount,
                'tax_rate' => 0.0,
                'tax_amount' => 0,
                'category' => 'room',
                'source_type' => Booking::class,
                'source_id' => $booking->id,
            ]];

            foreach ($booking->folioItems->whereNotIn('type', [FolioItem::TYPE_PAYMENT, FolioItem::TYPE_ROOM, FolioItem::TYPE_DISCOUNT])
                ->where('is_complimentary', false)->sortBy('id') as $item) {
                $items[] = [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => (int) $item->unit_price,
                    'total_price' => (int) $item->total_price,
                    'tax_rate' => 0.0,
                    'tax_amount' => 0,
                    'category' => $item->type,
                    'source_type' => FolioItem::class,
                    'source_id' => $item->id,
                    'tax_rate_code' => $item->vat_rate_code,
                    'vat_reason' => $item->vat_reason,
                ];
            }

            $discount = (int) $booking->discount_amount;
            if ($discount > 0) {
                $items[] = [
                    'description' => 'Remise du séjour',
                    'quantity' => 1,
                    'unit_price' => -$discount,
                    'total_price' => -$discount,
                    'category' => FolioItem::TYPE_DISCOUNT,
                ];
            }

            $taxTotal = 0;
            foreach (collect($items)->groupBy(fn ($item) => $item['tax_rate_code'] ?? '', preserveKeys: true) as $code => $group) {
                $tax = $taxation->breakdownLines($group->pluck('total_price')->all(), $code === '' ? null : $code);
                foreach (array_values($group->keys()->all()) as $offset => $index) {
                    $line = $tax['lines'][$offset];
                    $items[$index]['tax_rate'] = $line->ratePercentage();
                    $items[$index]['tax_rate_code'] = $line->rateCode;
                    $items[$index]['tax_amount'] = $line->vat;
                    $items[$index]['tax_surtax_amount'] = $line->surtax;
                }
                $taxTotal += $tax['total']->vat;
            }

            $touristTax = (int) ($booking->tourist_tax_amount ?? 0);
            $totalAmount = (int) $booking->total_amount;
            $paidAmount = (int) $booking->paid_amount;
            $balanceDue = max(0, $totalAmount - $paidAmount);

            $invoice = Invoice::create([
                'kind' => Invoice::KIND_SEJOUR,
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => $invoiceDate->toDateString(),
                'subtotal' => max(0, $totalAmount - $touristTax),
                'tax_amount' => $taxTotal,
                'tourist_tax_amount' => $touristTax,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'balance_due' => $balanceDue,
                'status' => $balanceDue <= 0 ? 'paid' : 'sent',
                'legal_notes' => 'République du Cameroun — Jeu de démonstration',
            ]);

            $createdItemsModels = $invoice->items()->createMany($items);

            Payment::query()
                ->where('booking_id', $booking->id)
                ->whereNull('invoice_id')
                ->where('status', 'completed')
                ->update(['invoice_id' => $invoice->id]);

            $createdInvoices[] = (int) $invoice->id;
            foreach ($createdItemsModels as $m) {
                $createdItems[] = (int) $m->id;
            }
        }

        $remaining = $limit !== null
            ? Booking::query()
                ->where('booking_number', 'like', 'DEMO-%')
                ->whereIn('status', [BookingStatus::COMPLETED->value, BookingStatus::CHECKED_OUT->value])
                ->whereDoesntHave('invoice')
                ->count()
            : 0;

        return ['invoices' => $createdInvoices, 'invoice_items' => $createdItems, 'remaining' => $remaining];
    }

    private function postChronologicalLedger(
        CarbonImmutable $start,
        CarbonImmutable $end,
        CarbonImmutable $today,
        bool $closeNightAudits,
        LedgerPostingService $posting,
        NightAuditService $nightAudit,
    ): void {
        // S'assure que chaque exercice touché par la plage existe sans dupliquer un exercice déjà ouvert.
        for ($year = $start->year; $year <= $end->year; $year++) {
            $yearAnchor = CarbonImmutable::create($year, 1, 1);
            if (FiscalYear::forDate($yearAnchor) === null) {
                FiscalYear::openYear($year);
            }
        }

        // Factures fournisseurs de démonstration (imputées au journal AC)
        SupplierInvoice::query()
            ->whereNull('posted_at')
            ->whereDate('invoice_date', '>=', $start->toDateString())
            ->whereDate('invoice_date', '<=', $end->toDateString())
            ->with('supplier')
            ->orderBy('invoice_date')
            ->get()
            ->each(function (SupplierInvoice $si) use ($posting) {
                if (NightAudit::isClosed(CarbonImmutable::parse($si->invoice_date))) {
                    return;
                }
                if ($posting->postSupplierInvoice($si)) {
                    $si->update(['posted_at' => now()]);
                }
            });

        $cursor = $start;
        while ($cursor->lessThanOrEqualTo($end)) {
            $alreadyClosed = NightAudit::isClosed($cursor);
            if ($alreadyClosed) {
                $cursor = $cursor->addDay();

                continue;
            }

            try {
                if ($closeNightAudits && $cursor->lessThan($today)) {
                    $nightAudit->run($cursor, 'Clôture automatique — jeu de démonstration');
                } else {
                    $posting->postDay($cursor);
                }
            } catch (\Throwable) {
                // Continue sur la journée suivante si un verrouillage préexistant s'applique.
            }

            $cursor = $cursor->addDay();
        }
    }

    /**
     * Crée 1 immobilisation et 1 relevé bancaire rapproché en s'appuyant sur des écritures validées.
     *
     * @return array{fixed_assets: list<int>, bank_statements: list<int>}
     */
    private function seedFixedAssetsAndBankStatement(
        CarbonImmutable $start,
        CarbonImmutable $end,
        LedgerService $ledger,
        FixedAssetRegister $assetRegister,
        BankReconciliation $bankReconciliation,
    ): array {
        $assetIds = [];
        $statementIds = [];

        $targetDate = $end->lessThan(CarbonImmutable::today()) ? $end : $end->subDay();
        if ($targetDate->lessThan($start)) {
            $targetDate = $start;
        }
        // Choisit un jour non clôturé pour l'écriture d'acquisition (ou la date du jour).
        $entryDate = NightAudit::isClosed($targetDate) ? CarbonImmutable::today() : $targetDate;

        if (Schema::hasTable('fixed_assets') && ! FixedAsset::query()->where('reference', 'DEMO-IMM-001')->exists()) {
            try {
                $entry = $ledger->post(
                    journalCode: Journal::BANK,
                    date: $entryDate,
                    label: 'Acquisition matériel hôtelier & équipement cuisine (Démo)',
                    lines: [
                        ['account' => '244000', 'debit' => 350000000, 'label' => 'Mobilier & équipement suites'],
                        ['account' => Account::BANK, 'credit' => 350000000, 'label' => 'Virement fournisseur équipement'],
                    ],
                    reference: 'DEMO-IMMO-01'
                );
                $acqLine = $entry->lines()->where('account_code', '244000')->first();
                if ($acqLine) {
                    $asset = $assetRegister->register([
                        'reference' => 'DEMO-IMM-001',
                        'label' => 'Mobilier & Équipement Suites Hôtel',
                        'journal_entry_line_id' => $acqLine->id,
                        'in_service_on' => $entryDate->toDateString(),
                        'useful_months' => 60,
                        'residual_amount' => 0,
                        'depreciation_account' => '284000',
                        'charge_account' => '681200',
                    ]);
                    $assetIds[] = (int) $asset->id;
                }
            } catch (\Throwable) {
                // Ignore si le compte ou la période ne permet pas l'écriture.
            }
        }

        $statementRef = 'DEMO-REL-'.$end->format('Ym');
        if (Schema::hasTable('bank_statements')
            && ! BankStatement::query()->where('account_code', Account::BANK)->where('reference', $statementRef)->exists()) {
            $bankLines = JournalEntryLine::query()
                ->where('account_code', Account::BANK)
                ->whereHas('entry', fn ($q) => $q->whereNotNull('posted_at'))
                ->with('entry')
                ->orderBy('id')
                ->limit(4)
                ->get();

            if ($bankLines->isNotEmpty()) {
                $items = [];
                $pos = 1;
                foreach ($bankLines as $line) {
                    $signed = (int) $line->debit - (int) $line->credit;
                    if ($signed === 0) {
                        continue;
                    }
                    $items[] = [
                        'position' => $pos++,
                        'booked_on' => $line->entry->entry_date->toDateString(),
                        'reference' => 'CHQ-DEMO-'.str_pad((string) $line->id, 5, '0', STR_PAD_LEFT),
                        'label' => mb_substr($line->label ?: ($line->entry->label ?? 'Mouvement bancaire'), 0, 200),
                        'amount' => $signed,
                    ];
                }

                if ($items !== []) {
                    $digest = hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
                    $statement = BankStatement::create([
                        'account_code' => Account::BANK,
                        'reference' => $statementRef,
                        'digest' => $digest,
                    ]);
                    foreach ($items as $item) {
                        $lineId = DB::table('bank_statement_lines')->insertGetId($item + [
                            'bank_statement_id' => $statement->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        // Rapproche toutes les lignes sauf la dernière pour laisser 1 ligne à pointer en démo.
                        if ($item['position'] < count($items)) {
                            $candidate = $bankLines->get($item['position'] - 1);
                            if ($candidate) {
                                try {
                                    $stmtLine = BankStatementLine::findOrFail($lineId);
                                    $bankReconciliation->setMatch($stmtLine, (int) $candidate->id);
                                } catch (\Throwable) {
                                }
                            }
                        }
                    }
                    $statementIds[] = (int) $statement->id;
                }
            }
        }

        return ['fixed_assets' => $assetIds, 'bank_statements' => $statementIds];
    }

    /**
     * Exclut les écritures pointées par un relevé ou une immobilisation non-démo.
     *
     * @param  list<int>  $entryIds
     * @return list<int>
     */
    private function filterUnreferencedEntries(array $entryIds): array
    {
        $lineIds = JournalEntryLine::query()->whereIn('journal_entry_id', $entryIds)->pluck('id')->all();
        if ($lineIds === []) {
            return $entryIds;
        }

        $protectedEntryIds = [];
        if (Schema::hasTable('bank_statement_lines')) {
            $blockedLines = DB::table('bank_statement_lines')
                ->whereIn('journal_entry_line_id', $lineIds)
                ->pluck('journal_entry_line_id')
                ->all();
            if ($blockedLines !== []) {
                $protectedEntryIds = array_merge(
                    $protectedEntryIds,
                    JournalEntryLine::query()->whereIn('id', $blockedLines)->pluck('journal_entry_id')->all()
                );
            }
        }
        if (Schema::hasTable('fixed_assets')) {
            $blockedAssets = DB::table('fixed_assets')
                ->whereIn('journal_entry_line_id', $lineIds)
                ->pluck('journal_entry_line_id')
                ->all();
            if ($blockedAssets !== []) {
                $protectedEntryIds = array_merge(
                    $protectedEntryIds,
                    JournalEntryLine::query()->whereIn('id', $blockedAssets)->pluck('journal_entry_id')->all()
                );
            }
        }

        $protectedSet = array_flip(array_map('intval', $protectedEntryIds));

        return array_values(array_filter($entryIds, fn (int $id) => ! isset($protectedSet[$id])));
    }

    /**
     * Supprime uniquement les écritures démo enregistrées (contournement temporaire des
     * triggers d'immutabilité pendant la purge, puis réactivation immédiate).
     *
     * @param  list<int>  $entryIds
     * @return array{lines: int, entries: int}
     */
    private function deleteDemoJournalEntries(array $entryIds): array
    {
        $driver = DB::getDriverName();
        $linesDeleted = 0;
        $entriesDeleted = 0;

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE journal_entry_lines DISABLE TRIGGER ledger_line_guard');
            DB::statement('ALTER TABLE journal_entries DISABLE TRIGGER ledger_entry_guard');
            try {
                foreach (array_chunk($entryIds, 2000) as $chunkIds) {
                    if (Schema::hasTable('ledger_stock_movements')) {
                        DB::table('ledger_stock_movements')->whereIn('journal_entry_id', $chunkIds)->delete();
                    }
                    if (Schema::hasTable('ledger_reconciliation_events')) {
                        $lineIds = DB::table('journal_entry_lines')->whereIn('journal_entry_id', $chunkIds)->pluck('id')->all();
                        if ($lineIds !== []) {
                            DB::table('ledger_reconciliation_events')->whereIn('line_id', $lineIds)->delete();
                        }
                    }
                    // Rompt d'abord les liens internes reversed_by_id / reverses_id dans le lot démo.
                    DB::table('journal_entries')->whereIn('id', $chunkIds)->update(['reversed_by_id' => null, 'reverses_id' => null]);
                    $linesDeleted += DB::table('journal_entry_lines')->whereIn('journal_entry_id', $chunkIds)->delete();
                    $entriesDeleted += DB::table('journal_entries')->whereIn('id', $chunkIds)->delete();
                }
            } finally {
                DB::statement('ALTER TABLE journal_entries ENABLE TRIGGER ledger_entry_guard');
                DB::statement('ALTER TABLE journal_entry_lines ENABLE TRIGGER ledger_line_guard');
            }
        } else {
            // SQLite (tests) : sauvegarde et réinstalle les triggers de suppression le temps du nettoyage démo.
            $triggers = DB::select(
                "SELECT name, sql FROM sqlite_master WHERE type = 'trigger' AND tbl_name IN ('journal_entries', 'journal_entry_lines')"
            );
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_line_delete_guard; DROP TRIGGER IF EXISTS ledger_entry_delete_guard; DROP TRIGGER IF EXISTS ledger_entry_update_guard;');
            try {
                foreach (array_chunk($entryIds, 500) as $chunkIds) {
                    if (Schema::hasTable('ledger_stock_movements')) {
                        DB::table('ledger_stock_movements')->whereIn('journal_entry_id', $chunkIds)->delete();
                    }
                    if (Schema::hasTable('ledger_reconciliation_events')) {
                        $lineIds = DB::table('journal_entry_lines')->whereIn('journal_entry_id', $chunkIds)->pluck('id')->all();
                        if ($lineIds !== []) {
                            DB::table('ledger_reconciliation_events')->whereIn('line_id', $lineIds)->delete();
                        }
                    }
                    DB::table('journal_entries')->whereIn('id', $chunkIds)->update(['reversed_by_id' => null, 'reverses_id' => null]);
                    $linesDeleted += DB::table('journal_entry_lines')->whereIn('journal_entry_id', $chunkIds)->delete();
                    $entriesDeleted += DB::table('journal_entries')->whereIn('id', $chunkIds)->delete();
                }
            } finally {
                foreach ($triggers as $trg) {
                    if (in_array($trg->name, ['ledger_line_delete_guard', 'ledger_entry_delete_guard', 'ledger_entry_update_guard'], true) && $trg->sql) {
                        DB::unprepared($trg->sql);
                    }
                }
            }
        }

        return ['lines' => $linesDeleted, 'entries' => $entriesDeleted];
    }
}
