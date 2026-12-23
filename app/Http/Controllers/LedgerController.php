<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\NightAudit;
use App\Models\TaxRate;
use App\Services\ClientInvoiceLedgerHelper;
use App\Services\LedgerPostingService;
use App\Services\LedgerReportService;
use App\Services\LedgerService;
use App\Services\NightAuditService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Comptabilité générale (SYSCOHADA révisé).
 *
 * Coexiste avec AccountingController, qui tient la comptabilité de caisse :
 * l'un répond à « combien est entré aujourd'hui », l'autre à l'obligation
 * légale et au pilotage. Les deux lisent les mêmes faits.
 */
class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly LedgerReportService $reports,
    ) {}

    /** Tableau de bord : santé du grand livre et état des périodes. */
    public function index(Request $request): View
    {
        $exercice = $this->reports->currentFiscalYear();
        $periode = $this->period($request, $exercice);

        $balance = $this->reports->balance($periode['from'], $periode['to']);
        $totaux = $this->reports->balanceTotals($balance);

        // Périodes dont le délai de verrouillage est dépassé : c'est le
        // signal que l'Article 22 n'est plus respecté.
        $enRetard = $exercice
            ? $exercice->periods()->get()->filter(fn (FiscalPeriod $p) => $p->isOverdue())
            : collect();

        $dernieres = JournalEntry::with('journal')->latest('entry_date')->latest('id')->limit(8)->get();

        return view('accounting.ledger.index', compact('exercice', 'periode', 'balance', 'totaux', 'enRetard',
            'dernieres'));
    }

    /** Plan de comptes & comptes tiers. */
    public function accounts(Request $request): View
    {
        $classe = $request->filled('classe') ? (int) $request->input('classe') : null;
        $tab = $request->query('tab') === 'tiers' ? 'tiers' : 'general';

        $searchAccounts = Account::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $terme = trim((string) $request->input('q'));
                $q->where(fn ($sub) => $sub->where('code', 'like', "%{$terme}%")
                    ->orWhere('label', 'like', "%{$terme}%"));
            })
            ->orderBy('code')
            ->get();

        $generalAll = $searchAccounts->filter(fn (Account $account) => ! $account->isThirdParty());
        $tiersAccounts = $searchAccounts->filter(fn (Account $account) => $account->isThirdParty())->values();

        $generalAccounts = $generalAll
            ->when($classe !== null, fn ($c) => $c->where('account_class', $classe))
            ->groupBy('account_class');

        return view('accounting.ledger.accounts', [
            'tab' => $tab,
            'classe' => $classe,
            'comptes' => $generalAccounts,
            'tiersAccounts' => $tiersAccounts,
            'generalCount' => $generalAll->count(),
            'tiersCount' => $tiersAccounts->count(),
        ]);
    }

    public function storeAccountConfiguration(Request $request): RedirectResponse
    {
        $kind = $request->input('kind', 'account');

        if ($kind === 'center') {
            $data = $request->validate([
                'code' => ['required', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
                'label' => ['required', 'string', 'max:100'],
            ]);
            DB::table('ledger_analytic_centers')->upsert(
                [$data + ['created_at' => now(), 'updated_at' => now()]], ['code'], ['label', 'updated_at'],
            );

            return redirect()->route('accounting.ledger.accounts')->with('success', 'Le référentiel a été mis à jour.');
        }

        if ($kind === 'rate') {
            $data = $request->validate([
                'code' => ['required', 'regex:/^[A-Z][A-Z0-9_]{1,19}$/', 'unique:tax_rates,code'],
                'label' => ['required', 'string', 'max:120'],
                'rate_basis_points' => ['required', 'integer', 'min:0', 'max:10000'],
                'surtax_basis_points' => ['required', 'integer', 'min:0', 'lte:rate_basis_points'],
                'legal_reference' => ['required', 'string', 'max:180'],
                'effective_on' => ['required', 'date_format:Y-m-d'],
                'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_on'],
            ]);
            TaxRate::create($data + ['is_active' => true, 'is_default' => false]);

            return redirect()->route('accounting.ledger.accounts')->with('success', 'Le référentiel a été mis à jour.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:8', 'regex:/^[1-9][0-9]{2,7}$/', 'unique:accounts,code'],
            'label' => ['required', 'string', 'max:180'],
            'account_type' => ['nullable', Rule::in(['general', 'tiers'])],
            'is_postable' => ['required', 'boolean'],
            'is_collective' => ['nullable', 'boolean'],
        ], [
            'code.min' => 'Le code du compte doit contenir au moins 3 caractères.',
            'code.max' => 'Le code du compte ne peut pas dépasser 8 caractères.',
            'code.regex' => 'Le code du compte doit contenir entre 3 et 8 chiffres (classe 1 à 9).',
            'code.unique' => 'Ce numéro de compte existe déjà dans le plan comptable.',
        ]);

        $isThirdParty = ($data['account_type'] ?? null) === 'tiers'
            || (bool) ($data['is_collective'] ?? false);

        $account = Account::create([
            'code' => $data['code'],
            'label' => trim((string) $data['label']),
            'account_class' => (int) $data['code'][0],
            'is_postable' => (bool) $data['is_postable'],
            'is_collective' => $isThirdParty,
            'is_active' => true,
        ]);

        $targetTab = $account->isThirdParty() ? 'tiers' : 'general';
        $planLabel = $account->isThirdParty() ? 'Plan tiers' : 'Plan général';
        $classLabel = Account::CLASS_LABELS[$account->account_class] ?? ('Classe '.$account->account_class);

        return redirect()
            ->route('accounting.ledger.accounts', ['tab' => $targetTab])
            ->with('success', "Le compte {$account->code} — {$account->label} a été créé dans le {$planLabel} (classe {$account->account_class} — {$classLabel}).");
    }

    /** Journaux et leurs écritures. */
    public function journals(Request $request): View
    {
        $exercice = $this->reports->currentFiscalYear();
        $periode = $this->period($request, $exercice);

        $journaux = Journal::orderBy('code')->get();
        $journal = $request->filled('journal')
            ? $journaux->firstWhere('id', (int) $request->input('journal'))
            : null;

        $ecritures = $this->reports->entries($periode['from'], $periode['to'], $journal?->id);

        return view('accounting.ledger.journals', compact('journaux', 'journal', 'ecritures', 'periode'));
    }

    /** Grand livre d'un compte. */
    public function generalLedger(Request $request): View
    {
        $exercice = $this->reports->currentFiscalYear();
        $periode = $this->period($request, $exercice);

        $comptes = $this->reports->movedAccounts($periode['from'], $periode['to']);
        $code = $request->input('compte') ?: $comptes->first()?->code;

        $compte = $code ? Account::where('code', $code)->first() : null;
        $detail = $compte ? $this->reports->generalLedger($compte->code, $periode['from'], $periode['to']) : null;

        return view('accounting.ledger.general', compact('comptes', 'compte', 'detail', 'periode'));
    }

    /** Balance générale. */
    public function balance(Request $request): View
    {
        $exercice = $this->reports->currentFiscalYear();
        $periode = $this->period($request, $exercice);
        $classe = $request->filled('classe') ? (int) $request->input('classe') : null;

        $balance = $this->reports->balance($periode['from'], $periode['to'], $classe);
        $totaux = $this->reports->balanceTotals($balance);

        return view('accounting.ledger.balance', compact('balance', 'totaux', 'periode', 'classe'));
    }

    /** Détail d'une écriture. */
    public function show(JournalEntry $entry, ClientInvoiceLedgerHelper $invoiceHelper): View
    {
        $entry->load(['lines.auxiliary', 'journal', 'period', 'reverses', 'reversedBy', 'createdBy', 'updatedBy', 'validatedBy']);
        $centers = JournalEntryLine::centers();
        $invoiceLink = $invoiceHelper->editionLinkForEntry($entry);
        $auditHistory = AuditLog::query()
            ->with('user:id,name')
            ->where('module', 'accounting')
            ->where('event_type', 'like', 'ledger_entry_%')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->filter(fn (AuditLog $log) => (int) ($log->payload['entry_id'] ?? 0) === $entry->id)
            ->values();

        return view('accounting.ledger.entry', compact('entry', 'centers', 'invoiceLink', 'auditHistory'));
    }

    /** Contre-passation d'une écriture. */
    public function reverse(Request $request, JournalEntry $entry): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'reason.required' => 'Une contre-passation doit être motivée.',
        ]);

        try {
            $date = isset($validated['date']) ? Carbon::parse($validated['date']) : now();
            $extourne = $this->ledger->reverse($entry, $date, $validated['reason']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('accounting.ledger.entry', $extourne)
            ->with('success', 'L’écriture a été contre-passée.');
    }

    // ── Périodes et exercices ───────────────────────────────────────────────

    /** Exercices et état de verrouillage de leurs périodes. */
    public function periods(): View
    {
        $exercices = FiscalYear::with(['periods.lockedBy:id,name', 'periods.unlockedBy:id,name'])
            ->orderByDesc('starts_on')
            ->get();

        return view('accounting.ledger.periods', compact('exercices'));
    }

    /** Ouvre un exercice et ses douze périodes. */
    public function openYear(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        FiscalYear::openYear((int) $validated['year']);

        return back()->with('success', "L’exercice {$validated['year']} est ouvert.");
    }

    /** Verrouille une période — irréversible (Article 22). */
    public function lockPeriod(FiscalPeriod $period): RedirectResponse
    {
        if ($period->isLocked()) {
            return back()->with('error', 'Cette période est déjà verrouillée.');
        }

        try {
            $this->ledger->lockPeriod($period);
        } catch (\RuntimeException $error) {
            return back()->with('error', $error->getMessage());
        }

        return back()->with('success', "La période {$period->label()} est verrouillée. Toute correction passera désormais par une contre-passation.");
    }

    /** Déverrouille exceptionnellement une période (exclusivement comptable, pour contre-passation / cut-off). */
    public function unlockPeriod(Request $request, FiscalPeriod $period): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Un motif est obligatoire pour déverrouiller une période verrouillée.',
            'reason.min' => 'Le motif de déverrouillage doit contenir au moins 5 caractères.',
        ]);

        try {
            $unlocked = $this->ledger->unlockPeriod($period, $validated['reason']);
        } catch (\RuntimeException $error) {
            return back()->with('error', $error->getMessage());
        }

        return back()->with('success', "La période {$unlocked->label()} a été déverrouillée pour contre-passation. Pensez à la reverrouiller après régularisation.");
    }

    // ── Clôture journalière (night audit) ───────────────────────────────────

    public function nightAudits(Request $request): View
    {
        $cloture = app(NightAuditService::class);

        $jour = $request->filled('date')
            ? Carbon::parse($request->input('date'))->startOfDay()
            : now()->copy()->subDay()->startOfDay();

        $apercu = $cloture->preview($jour);
        $enAttente = $cloture->pendingDays();

        $historique = NightAudit::with('closedBy')
            ->select(['audit_date', 'closed_at', 'closed_by', 'revenue_accommodation', 'revenue_restaurant',
                'revenue_shop', 'revenue_total', 'cash_discrepancy'])
            ->orderByDesc('audit_date')
            ->paginate(15)
            ->withQueryString();

        return view('accounting.ledger.night-audit', compact('apercu', 'enAttente', 'historique', 'jour'));
    }

    public function runNightAudit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $audit = app(NightAuditService::class)
                ->run(Carbon::parse($validated['date']), $validated['notes'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "Journée du {$audit->audit_date->format('d/m/Y')} clôturée — {$audit->entries_posted} écriture(s).";

        // Un écart de caisse se signale, il ne se noie pas dans un message
        // de succès : c'est précisément ce que la clôture sert à révéler.
        if ($audit->hasDiscrepancy()) {
            $ecart = number_format(abs($audit->cash_discrepancy) / 100, 0, ',', ' ');
            $message .= " Attention : écart de caisse de {$ecart} FCFA constaté.";
        }

        return redirect()
            ->route('accounting.ledger.night_audit', ['date' => $audit->audit_date->toDateString()])
            ->with('success', $message);
    }

    // ── Balance d'ouverture (à-nouveaux) ────────────────────────────────────

    public function openingBalance(Request $request): View
    {
        $exercice = $request->filled('exercice')
            ? FiscalYear::find((int) $request->input('exercice'))
            : $this->reports->currentFiscalYear();

        $exercices = FiscalYear::orderByDesc('starts_on')->get();

        // Seuls les comptes de bilan se reprennent : les comptes de gestion
        // repartent à zéro à chaque exercice.
        $comptes = Account::postable()->where('account_class', '<=', 5)->orderBy('code')->get();

        // Stock repris à l'économat sur l'exercice : il n'entre au grand livre
        // que par ces à-nouveaux. Les lignes de classe 3 sont proposées d'office.
        $repriseStock = $exercice
            ? app(LedgerPostingService::class)->openingStockByAccount($exercice->starts_on, $exercice
                ->ends_on)
            : [];

        return view('accounting.ledger.opening', compact('exercice', 'exercices', 'comptes', 'repriseStock'));
    }

    public function storeOpeningBalance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'fiscal_year_id' => ['required', 'exists:fiscal_years,id'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.account' => ['nullable', 'string', 'exists:accounts,code'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $exercice = FiscalYear::findOrFail($validated['fiscal_year_id']);

        // Montants saisis en francs, stockés en centimes.
        $lignes = collect($validated['lines'])
            ->filter(fn ($l) => ! empty($l['account']) && ((float) ($l['debit'] ?? 0) > 0 || (float) ($l['credit']
                ?? 0) > 0))
            ->map(fn ($l) => [
                'account' => $l['account'],
                'debit' => (int) round((float) ($l['debit'] ?? 0) * 100),
                'credit' => (int) round((float) ($l['credit'] ?? 0) * 100),
            ])
            ->values()
            ->all();

        if ($lignes === []) {
            return back()->with('error', 'Aucune ligne renseignée.')->withInput();
        }

        try {
            $this->ledger->postOpeningBalance($exercice, $lignes);
        } catch (\RuntimeException $e) {
            // Le déséquilibre est le cas le plus fréquent : le message du
            // service chiffre l'écart, on le remonte tel quel.
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()
            ->route('accounting.ledger.balance')
            ->with('success', "Les à-nouveaux de l’{$exercice->label} ont été repris.");
    }

    /**
     * Découpe la période demandée. Par défaut, l'exercice courant en entier :
     * une balance se lit sur l'exercice, pas sur le mois.
     *
     * @return array{from: Carbon, to: Carbon, label: string}
     */
    private function period(Request $request, ?FiscalYear $exercice): array
    {
        if ($request->filled('from') && $request->filled('to')) {
            try {
                $from = Carbon::parse($request->input('from'))->startOfDay();
                $to = Carbon::parse($request->input('to'))->endOfDay();

                if ($to->lt($from)) {
                    [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
                }

                return ['from' => $from, 'to' => $to, 'label' => $from->format('d/m/Y').' – '.$to->format('d/m/Y')];
            } catch (\Throwable) {
                // Retombe sur l'exercice.
            }
        }

        $from = $exercice?->starts_on->copy()->startOfDay() ?? now()->startOfYear();
        $to = $exercice?->ends_on->copy()->endOfDay() ?? now()->endOfYear();

        return ['from' => $from, 'to' => $to, 'label' => $exercice?->label ?? 'Exercice '.now()->year];
    }
}
