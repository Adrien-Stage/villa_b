<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Services\ClientInvoiceLedgerHelper;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Saisie manuelle, modification de brouillons et validation d'écritures
 * comptables SYSCOHADA liées aux facturations clients.
 */
class LedgerManualEntryController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly ClientInvoiceLedgerHelper $invoiceHelper,
    ) {}

    public function create(Request $request): View
    {
        $invoiceKey = trim((string) $request->query('invoice', ''));
        $preset = $invoiceKey !== '' ? $this->invoiceHelper->resolveForLedger($invoiceKey) : null;

        return view('accounting.ledger.entry-form', $this->formViewData(null, $preset));
    }

    public function invoicePreset(Request $request): JsonResponse
    {
        $key = trim((string) $request->query('invoice', ''));
        $preset = $key !== '' ? $this->invoiceHelper->resolveForLedger($key) : null;

        if (! $preset) {
            return response()->json(['found' => false], 404);
        }

        $active = $this->invoiceHelper->activeEntryForSource($preset['source_type'], $preset['source_id']);

        return response()->json([
            'found' => true,
            'edition_key' => $preset['edition_key'],
            'number' => $preset['number'],
            'date' => $preset['date'],
            'journal_code' => $preset['journal_code'],
            'label' => $preset['label'],
            'third_party' => $preset['third_party'],
            'customer_id' => $preset['customer_id'],
            'total_ttc' => $preset['total_ttc'],
            'lines' => $preset['lines'],
            'existing_entry' => $active ? [
                'id' => $active->id,
                'number' => $active->number(),
                'is_draft' => $active->isDraft(),
                'url' => $active->isDraft()
                    ? route('accounting.ledger.entry.edit', $active)
                    : route('accounting.ledger.entry', $active),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedPayload($request);
        [$source, $schema] = $this->resolveInvoiceBinding($data['invoice_key'], null);

        $validateNow = $data['action'] === 'validate';

        try {
            $entry = $this->ledger->post(
                journalCode: $data['journal_code'],
                date: Carbon::parse($data['entry_date']),
                label: $data['label'],
                lines: $data['lines'],
                source: $source,
                schema: $schema,
                reference: $data['reference'],
                autoPost: $validateNow,
                valueDate: $data['value_date'] ? Carbon::parse($data['value_date']) : null,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['entry' => $e->getMessage()])->withInput();
        }

        AuditLog::record(
            Auth::id(),
            'ledger_entry_created',
            "Saisie de l'écriture {$entry->number()} ({$entry->label})",
            'accounting',
            [
                'entry_id' => $entry->id,
                'action' => $data['action'],
                'invoice_key' => $data['invoice_key'],
                'total_debit' => $entry->totalDebit(),
                'created_by_name' => Auth::user()?->name,
            ]
        );

        return redirect()
            ->route('accounting.ledger.entry', $entry)
            ->with('success', $validateNow
                ? "Écriture {$entry->number()} enregistrée et validée au grand livre."
                : "Brouillon {$entry->number()} enregistré (modifiable avant validation).");
    }

    public function edit(JournalEntry $entry): View|RedirectResponse
    {
        if (! $entry->isDraft()) {
            return redirect()
                ->route('accounting.ledger.entry', $entry)
                ->with('error', 'Une écriture validée est intangible. Utilisez la contre-passation.');
        }

        $entry->load(['lines', 'journal', 'period', 'createdBy', 'updatedBy']);
        $link = $this->invoiceHelper->editionLinkForEntry($entry);

        return view('accounting.ledger.entry-form', $this->formViewData($entry, null, $link['edition_key'] ?? null));
    }

    public function update(Request $request, JournalEntry $entry): RedirectResponse
    {
        if (! $entry->isDraft()) {
            return redirect()
                ->route('accounting.ledger.entry', $entry)
                ->with('error', 'Une écriture validée ne peut plus être modifiée.');
        }

        $data = $this->validatedPayload($request);
        [$source, $schema] = $this->resolveInvoiceBinding($data['invoice_key'], $entry);
        $validateNow = $data['action'] === 'validate';

        try {
            $updated = $this->ledger->updateDraft(
                entry: $entry,
                journalCode: $data['journal_code'],
                date: Carbon::parse($data['entry_date']),
                label: $data['label'],
                lines: $data['lines'],
                reference: $data['reference'],
                valueDate: $data['value_date'] ? Carbon::parse($data['value_date']) : null,
                source: $source,
                schema: $schema,
                validateAfter: $validateNow,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['entry' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('accounting.ledger.entry', $updated)
            ->with('success', $validateNow
                ? "Brouillon modifié et validé au grand livre ({$updated->number()})."
                : "Brouillon {$updated->number()} modifié par ".(Auth::user()?->name ?? 'utilisateur').'.');
    }

    public function validateEntry(JournalEntry $entry): RedirectResponse
    {
        try {
            $validated = $this->ledger->validateDraft($entry);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('accounting.ledger.entry', $validated)
            ->with('success', "Écriture {$validated->number()} validée au grand livre.");
    }

    public function destroy(JournalEntry $entry): RedirectResponse
    {
        try {
            $this->ledger->deleteDraft($entry);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('accounting.ledger.journals')
            ->with('success', 'Brouillon supprimé.');
    }

    public function reverseAndRedraft(Request $request, JournalEntry $entry): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'reason.required' => 'Motif obligatoire pour contre-passer et recréer un brouillon.',
        ]);

        try {
            $date = isset($validated['date']) ? Carbon::parse($validated['date']) : now();
            $draft = $this->ledger->reverseAndRedraft($entry, $date, $validated['reason'], $this->invoiceHelper);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('accounting.ledger.entry.edit', $draft)
            ->with('success', "Écriture contre-passée. Brouillon correctif {$draft->number()} prêt à modifier.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request): array
    {
        $raw = $request->validate([
            'journal_code' => ['required', 'string', 'exists:journals,code'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'value_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:entry_date'],
            'reference' => ['nullable', 'string', 'max:80'],
            'label' => ['required', 'string', 'max:255'],
            'invoice_key' => ['nullable', 'string', 'max:40'],
            'action' => ['required', Rule::in(['draft', 'validate'])],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account' => ['required', 'string', 'exists:accounts,code'],
            'lines.*.label' => ['nullable', 'string', 'max:180'],
            'lines.*.auxiliary_id' => ['nullable', 'integer', 'exists:customers,id'],
            'lines.*.center' => ['nullable', 'string', 'max:40'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ], [
            'lines.required' => 'Renseignez au moins deux lignes (débit et crédit).',
            'lines.min' => 'Une écriture doit comporter au moins deux lignes.',
        ]);

        $customerIds = collect($raw['lines'])->pluck('auxiliary_id')->filter()->unique()->values()->all();
        $customers = $customerIds !== []
            ? Customer::query()->whereIn('id', $customerIds)->get()->keyBy('id')
            : collect();

        $lines = [];
        foreach ($raw['lines'] as $l) {
            $debitCentimes = (int) round((float) ($l['debit'] ?? 0) * 100);
            $creditCentimes = (int) round((float) ($l['credit'] ?? 0) * 100);
            if ($debitCentimes === 0 && $creditCentimes === 0) {
                continue;
            }
            $custId = ! empty($l['auxiliary_id']) ? (int) $l['auxiliary_id'] : null;
            $lines[] = [
                'account' => (string) $l['account'],
                'label' => isset($l['label']) && trim((string) $l['label']) !== '' ? trim((string) $l['label']) : null,
                'debit' => $debitCentimes,
                'credit' => $creditCentimes,
                'auxiliary' => $custId ? ($customers[$custId] ?? null) : null,
                'center' => isset($l['center']) && trim((string) $l['center']) !== '' ? trim((string) $l['center']) : null,
            ];
        }

        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => 'Une écriture doit comporter au moins deux lignes non nulles (débit et crédit).',
            ]);
        }

        return [
            'journal_code' => (string) $raw['journal_code'],
            'entry_date' => (string) $raw['entry_date'],
            'value_date' => $raw['value_date'] ?? null,
            'reference' => isset($raw['reference']) && trim((string) $raw['reference']) !== '' ? trim((string) $raw['reference']) : null,
            'label' => trim((string) $raw['label']),
            'invoice_key' => isset($raw['invoice_key']) && trim((string) $raw['invoice_key']) !== '' ? trim((string) $raw['invoice_key']) : null,
            'action' => (string) $raw['action'],
            'lines' => $lines,
        ];
    }

    /**
     * @return array{0: ?Model, 1: ?string}
     */
    private function resolveInvoiceBinding(?string $invoiceKey, ?JournalEntry $currentEntry): array
    {
        if ($invoiceKey === null) {
            return [null, null];
        }

        $doc = $this->invoiceHelper->resolveForLedger($invoiceKey);
        if (! $doc) {
            throw ValidationException::withMessages([
                'invoice_key' => 'Facture client sélectionnée introuvable.',
            ]);
        }

        $active = $this->invoiceHelper->activeEntryForSource($doc['source_type'], $doc['source_id']);
        if ($active !== null && ($currentEntry === null || $active->id !== $currentEntry->id)) {
            throw ValidationException::withMessages([
                'invoice_key' => "La facture {$doc['number']} est déjà rattachée à l'écriture {$active->number()}.",
            ]);
        }

        if ($currentEntry !== null
            && $currentEntry->source_type === $doc['source_type']
            && (int) $currentEntry->source_id === $doc['source_id']
            && $currentEntry->schema !== null) {
            return [$doc['model'], $currentEntry->schema];
        }

        return [
            $doc['model'],
            $this->invoiceHelper->availableSchemaForSource($doc['model'], $doc['canonical_schema']),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $preset
     * @return array<string, mixed>
     */
    private function formViewData(?JournalEntry $entry, ?array $preset, ?string $currentInvoiceKey = null): array
    {
        $initialLines = null;
        if ($entry !== null) {
            $initialLines = $entry->lines->map(fn ($l) => [
                'account' => $l->account_code,
                'label' => $l->label ?? '',
                'auxiliary_id' => $l->auxiliary_type === Customer::class ? $l->auxiliary_id : null,
                'center' => $l->analytic_center ?? '',
                'debit_fcfa' => $l->debit > 0 ? ($l->debit % 100 === 0 ? intdiv($l->debit, 100) : round($l->debit / 100, 2)) : '',
                'credit_fcfa' => $l->credit > 0 ? ($l->credit % 100 === 0 ? intdiv($l->credit, 100) : round($l->credit / 100, 2)) : '',
            ])->values()->all();
        } elseif ($preset !== null) {
            $initialLines = array_map(fn (array $l) => [
                'account' => $l['account'],
                'label' => $l['label'] ?? '',
                'auxiliary_id' => $l['auxiliary_id'],
                'center' => $l['center'] ?? '',
                'debit_fcfa' => ($l['debit_fcfa'] ?? 0) > 0 ? $l['debit_fcfa'] : '',
                'credit_fcfa' => ($l['credit_fcfa'] ?? 0) > 0 ? $l['credit_fcfa'] : '',
            ], $preset['lines']);
        } else {
            $initialLines = [
                ['account' => Account::CLIENTS, 'label' => '', 'auxiliary_id' => null, 'center' => '', 'debit_fcfa' => '', 'credit_fcfa' => ''],
                ['account' => Account::REVENUE_ACCOMMODATION, 'label' => '', 'auxiliary_id' => null, 'center' => JournalEntryLine::CENTER_ACCOMMODATION, 'debit_fcfa' => '', 'credit_fcfa' => ''],
            ];
        }

        return [
            'entry' => $entry,
            'preset' => $preset,
            'selectedInvoiceKey' => $currentInvoiceKey ?? ($preset['edition_key'] ?? ''),
            'initialLines' => $initialLines,
            'journals' => Journal::query()->orderBy('code')->get(),
            'accounts' => Account::query()->where('is_active', true)->where('is_postable', true)->orderBy('code')->get(['code', 'label', 'is_collective']),
            'customers' => Customer::query()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone']),
            'centers' => JournalEntryLine::centers(),
            'clientInvoices' => $this->invoiceHelper->listSelectableInvoices(),
        ];
    }
}
