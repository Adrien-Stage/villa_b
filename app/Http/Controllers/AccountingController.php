<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginatesLists;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Services\AccountingService;
use App\Services\DocumentExporter;
use App\Services\LedgerPostingService;
use App\Services\LedgerService;
use App\Services\RevenueJournal;
use App\Support\Document\Colonne;
use App\Support\Document\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module comptabilité (comptabilité de caisse). Piloté par le rôle Comptable
 * (+ manager / admin). Toute la logique de calcul vit dans AccountingService.
 */
class AccountingController extends Controller
{
    use PaginatesLists;

    private const EXPENSE_METHODS = ['cash', 'bank_transfer', 'orange_money', 'mtn_momo', 'check', 'other'];

    public function __construct(private readonly AccountingService $accounting) {}

    /** Tableau de bord comptable. */
    public function index(Request $request): View
    {
        $period = $this->period($request);
        $resultat = $this->accounting->compteDeResultat($period['from'], $period['to']);
        $recettes = $this->accounting->recettes($period['from'], $period['to']);
        $caisse = $this->accounting->caisse($period['from'], $period['to']);
        $creances = $this->accounting->creances();

        return view('accounting.index', compact('period', 'resultat', 'recettes', 'caisse', 'creances'));
    }

    /** Cahier des recettes et des dépenses (journal chronologique). */
    public function journal(Request $request): View
    {
        $period = $this->period($request);
        $entries = $this->accounting->journal($period['from'], $period['to']);

        $totalRecettes = (int) $entries->sum('recette');
        $totalDepenses = (int) $entries->sum('depense');

        return view('accounting.journal', compact('period', 'entries', 'totalRecettes', 'totalDepenses'));
    }

    /** Compte de résultat de la période. */
    public function incomeStatement(Request $request): View
    {
        $period = $this->period($request);
        $resultat = $this->accounting->compteDeResultat($period['from'], $period['to']);

        return view('accounting.income-statement', [
            'period' => $period,
            'resultat' => $resultat,
            'categories' => Expense::CATEGORIES,
        ]);
    }

    /** Créances : ce qu'on nous doit (instantané). */
    public function receivables(): View
    {
        $creances = $this->accounting->creances();

        return view('accounting.receivables', compact('creances'));
    }

    /** Caisse : sessions et rapprochement sur la période. */
    public function cash(Request $request): View
    {
        $period = $this->period($request);
        $caisse = $this->accounting->caisse($period['from'], $period['to']);

        return view('accounting.cash', compact('period', 'caisse'));
    }

    /**
     * Journal des encaissements : ce qui est entré, par point de vente et par
     * mode de règlement.
     *
     * C'est le document que l'établissement édite chaque jour. Il n'existait
     * pas : les recettes vivaient dans quatre tables sans rien pour les
     * réunir, et aucune ne savait de quel point de vente elle venait.
     */
    public function revenueJournal(Request $request, RevenueJournal $journal): View
    {
        $period = $this->revenueJournalPeriod($request);

        return view('accounting.revenue-journal', [
            'period' => $period,
            'journal' => $journal->forPeriod($period['from'], $period['to']),
        ]);
    }

    public function exportRevenueJournal(
        Request $request,
        RevenueJournal $journal,
        DocumentExporter $exporter
    ): Response|StreamedResponse {
        $format = (string) $request->query('format', DocumentExporter::FORMAT_PDF);
        if (! in_array($format, [
            DocumentExporter::FORMAT_IMPRESSION,
            DocumentExporter::FORMAT_PDF,
            DocumentExporter::FORMAT_EXCEL,
            DocumentExporter::FORMAT_CSV,
        ], true)) {
            abort(404);
        }

        $period = $this->revenueJournalPeriod($request);
        $data = $journal->forPeriod($period['from'], $period['to']);
        $document = $this->revenueJournalDocument($period, $data);

        if (Auth::id() !== null) {
            AuditLog::record(
                Auth::id(),
                'export',
                "Export journal des encaissements ({$format}, {$period['label']})",
                'accounting',
                ['format' => $format, 'mode' => $period['mode'], 'from' => $period['from']->toDateString(), 'to' => $period['to']->toDateString()]
            );
        }

        return $exporter->rendre($document, $format);
    }

    private function revenueJournalDocument(array $period, array $journalData): Document
    {
        $modeLabel = match ($period['mode']) {
            'day' => 'Jour',
            'month' => 'Mois',
            'range' => 'Période',
            'year' => 'Année',
            default => (string) $period['mode'],
        };

        $colonnes = [
            Colonne::dateHeure('paid_at', 'Date / Heure'),
            Colonne::texte('point_de_vente', 'Point de vente'),
            Colonne::texte('invoice_ref_display', 'Référence facture'),
            Colonne::texte('client', 'Client'),
            Colonne::montant('bucket_cash', 'Espèces'),
            Colonne::montant('bucket_mtn_momo', 'MTN Money'),
            Colonne::montant('bucket_orange_money', 'Orange Money'),
            Colonne::montant('bucket_card', 'Carte'),
            Colonne::montant('bucket_bank_transfer', 'Virement'),
        ];

        $totaux = [
            'bucket_cash' => (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_CASH] ?? 0),
            'bucket_mtn_momo' => (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_MTN] ?? 0),
            'bucket_orange_money' => (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_ORANGE] ?? 0),
            'bucket_card' => (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_CARD] ?? 0),
            'bucket_bank_transfer' => (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_TRANSFER] ?? 0),
        ];

        if ($journalData['has_legacy_momo_bucket']) {
            $colonnes[] = Colonne::montant('bucket_mobile_money', 'Mobile Money (ancien)');
            $totaux['bucket_mobile_money'] = (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_LEGACY_MOMO] ?? 0);
        }

        if ($journalData['has_other_bucket']) {
            $colonnes[] = Colonne::montant('bucket_other', 'Autres modes');
            $totaux['bucket_other'] = (int) ($journalData['par_bucket'][RevenueJournal::BUCKET_OTHER] ?? 0);
        }

        $colonnes[] = Colonne::montant('montant', 'Total');
        $totaux['montant'] = (int) $journalData['total'];

        $lignes = array_map(static function (array $row): array {
            $b = $row['bucket'];
            $m = (int) $row['montant'];

            return [
                'paid_at' => $row['paid_at'],
                'point_de_vente' => $row['point_de_vente'],
                'invoice_ref_display' => $row['is_pending_invoice']
                    ? 'Acompte — en attente de facture'
                    : ($row['invoice_ref'] ?: '—'),
                'client' => $row['client'],
                'bucket_cash' => $b === RevenueJournal::BUCKET_CASH ? $m : 0,
                'bucket_mtn_momo' => $b === RevenueJournal::BUCKET_MTN ? $m : 0,
                'bucket_orange_money' => $b === RevenueJournal::BUCKET_ORANGE ? $m : 0,
                'bucket_card' => $b === RevenueJournal::BUCKET_CARD ? $m : 0,
                'bucket_bank_transfer' => $b === RevenueJournal::BUCKET_TRANSFER ? $m : 0,
                'bucket_mobile_money' => $b === RevenueJournal::BUCKET_LEGACY_MOMO ? $m : 0,
                'bucket_other' => $b === RevenueJournal::BUCKET_OTHER ? $m : 0,
                'montant' => $m,
            ];
        }, $journalData['encaissements']);

        return Document::intitule('Journal des encaissements')
            ->sousTitre($period['label'])
            ->periode($period['from'], $period['to'])
            ->filtres([
                'Filtre' => $modeLabel,
                'Encaissements' => count($journalData['encaissements']).' pièce(s)',
            ])
            ->colonnes($colonnes)
            ->lignes($lignes)
            ->totaux($totaux)
            ->note('Les règlements par facture et par mode (Espèces, MTN Money, Orange Money, Carte, Virement) sont ventilés par point de vente. Les montants sur les exports tableur sont exprimés en FCFA.');
    }

    // ── Dépenses ─────────────────────────────────────────────────────────────

    public function expenses(Request $request): View
    {
        $period = $this->period($request);

        $requete = Expense::query()
            ->inPeriod($period['from'], $period['to']);

        // Le total porte sur la période entière, pas sur la page affichée : le
        // tirer du paginateur donnerait le cumul des quinze lignes visibles et
        // afficherait un montant faux dès la seconde page.
        $total = (int) (clone $requete)->sum('amount');

        $expenses = $requete
            ->with('recordedBy:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PAR_PAGE)
            ->withQueryString();

        return view('accounting.expenses', [
            'period' => $period,
            'expenses' => $expenses,
            'total' => $total,
            'categories' => Expense::CATEGORIES,
            'methods' => self::EXPENSE_METHODS,
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $this->validateExpense($request);

        Expense::create($this->expenseAttributes($request, $data));

        return redirect()
            ->route('accounting.expenses', ['month' => $request->input('month')])
            ->with('success', 'Dépense enregistrée.');
    }

    public function updateExpense(Request $request, Expense $expense): RedirectResponse
    {
        if ($refus = $this->refusSiComptabilisee($expense, $request)) {
            return $refus;
        }

        $data = $this->validateExpense($request);

        $attributes = $this->expenseAttributes($request, $data, $expense);
        $expense->update($attributes);

        return redirect()
            ->route('accounting.expenses', ['month' => $request->input('month')])
            ->with('success', 'Dépense mise à jour.');
    }

    public function destroyExpense(Request $request, Expense $expense): RedirectResponse
    {
        if ($refus = $this->refusSiComptabilisee($expense, $request)) {
            return $refus;
        }

        // Le justificatif part avec la dépense dans la corbeille.
        $expense->delete();

        return redirect()
            ->route('accounting.expenses', ['month' => $request->input('month')])
            ->with('success', 'Dépense supprimée.');
    }

    /**
     * Une dépense passée au grand livre ne se modifie ni ne se supprime ici :
     * l'écriture resterait, désaccordée du cahier des dépenses. La correction
     * passe par la contre-passation de l'écriture (comptabilité générale).
     */
    private function refusSiComptabilisee(Expense $expense, Request $request): ?RedirectResponse
    {
        if (app(LedgerService::class)->findBySource($expense,
            LedgerPostingService::SCHEMA_EXPENSE) === null) {
            return null;
        }

        return redirect()
            ->route('accounting.expenses', ['month' => $request->input('month')])
            ->withErrors(['expense' => 'Cette dépense est déjà comptabilisée : elle ne se modifie plus. Corrigez-la par une contre-passation de son écriture (Comptabilité générale › Journaux).']);
    }

    private function validateExpense(Request $request): array
    {
        return $request->validate([
            'occurred_at' => ['required', 'date'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'label' => ['required', 'string', 'max:180'],
            // Saisi en FCFA -> stocké en centimes
            'amount' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'payment_method' => ['nullable', Rule::in(self::EXPENSE_METHODS)],
            'receipt' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,pdf', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function expenseAttributes(Request $request, array $data, ?Expense $expense = null): array
    {
        $attributes = [
            'occurred_at' => Carbon::parse($data['occurred_at']),
            'category' => $data['category'],
            'label' => trim($data['label']),
            'amount' => (int) $data['amount'] * 100,
            'payment_method' => $data['payment_method'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        if ($expense === null) {
            $attributes['recorded_by'] = Auth::id();
        }

        if ($request->hasFile('receipt')) {
            if ($expense?->receipt_path) {
                Storage::disk('public')->delete($expense->receipt_path);
            }
            $attributes['receipt_path'] = $request->file('receipt')->store('expense_receipts', 'public');
        }

        return $attributes;
    }

    // ── Période ──────────────────────────────────────────────────────────────

    /**
     * Résout la période analysée : ?from & ?to explicites, sinon ?month=YYYY-MM,
     * sinon le mois courant.
     *
     * @return array{from:Carbon, to:Carbon, label:string, month:?string}
     */
    private function period(Request $request): array
    {
        if ($request->filled('from') && $request->filled('to')) {
            try {
                $from = Carbon::parse($request->input('from'))->startOfDay();
                $to = Carbon::parse($request->input('to'))->endOfDay();
                if ($to->lt($from)) {
                    [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
                }

                return [
                    'from' => $from,
                    'to' => $to,
                    'label' => $from->format('d/m/Y').' – '.$to->format('d/m/Y'),
                    'month' => null,
                ];
            } catch (\Throwable) {
                // Retombe sur le mois courant.
            }
        }

        $monthStr = (string) $request->input('month', now()->format('Y-m'));
        try {
            $from = Carbon::createFromFormat('Y-m', $monthStr)->startOfMonth();
        } catch (\Throwable) {
            $from = now()->startOfMonth();
            $monthStr = $from->format('Y-m');
        }

        return [
            'from' => $from,
            'to' => $from->copy()->endOfMonth(),
            'label' => $from->locale('fr')->isoFormat('MMMM YYYY'),
            'month' => $monthStr,
        ];
    }

    /**
     * Filtre avancé pour le Journal des encaissements :
     *   - day   (défaut : aujourd'hui)
     *   - month (YYYY-MM)
     *   - range (du ... au ...)
     *   - year  (YYYY)
     *
     * @return array{mode:string, from:Carbon, to:Carbon, label:string, date:string, month:string, year:int, prev_query:?array, next_query:?array, export_query:array<string, string|int>}
     */
    private function revenueJournalPeriod(Request $request): array
    {
        $mode = $request->input('mode');
        if (! in_array($mode, ['day', 'month', 'range', 'year'], true)) {
            if ($request->filled('from') || $request->filled('to')) {
                $mode = 'range';
            } elseif ($request->filled('month')) {
                $mode = 'month';
            } elseif ($request->filled('year')) {
                $mode = 'year';
            } else {
                $mode = 'day';
            }
        }

        $today = now();
        $dateVal = $today->toDateString();
        $monthVal = $today->format('Y-m');
        $yearVal = (int) $today->year;
        $prevQuery = null;
        $nextQuery = null;

        if ($mode === 'range') {
            try {
                $from = Carbon::parse((string) $request->input('from', $today->toDateString()))->startOfDay();
            } catch (\Throwable) {
                $from = $today->copy()->startOfDay();
            }
            try {
                $to = Carbon::parse((string) $request->input('to', $from->toDateString()))->endOfDay();
            } catch (\Throwable) {
                $to = $from->copy()->endOfDay();
            }
            if ($to->lt($from)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            $label = 'Du '.$from->format('d/m/Y').' au '.$to->format('d/m/Y');
        } elseif ($mode === 'month') {
            $monthVal = (string) $request->input('month', $monthVal);
            try {
                $from = Carbon::createFromFormat('Y-m', $monthVal)->startOfMonth();
            } catch (\Throwable) {
                $from = $today->copy()->startOfMonth();
                $monthVal = $from->format('Y-m');
            }
            $to = $from->copy()->endOfMonth();
            $label = $from->locale('fr')->isoFormat('MMMM YYYY');
            $prevQuery = ['mode' => 'month', 'month' => $from->copy()->subMonth()->format('Y-m')];
            $nextQuery = ['mode' => 'month', 'month' => $from->copy()->addMonth()->format('Y-m')];
        } elseif ($mode === 'year') {
            $yearRaw = (int) $request->input('year', $yearVal);
            $yearVal = ($yearRaw >= 2000 && $yearRaw <= 2100) ? $yearRaw : (int) $today->year;
            $from = Carbon::create($yearVal, 1, 1)->startOfDay();
            $to = Carbon::create($yearVal, 12, 31)->endOfDay();
            $label = 'Année '.$yearVal;
            $prevQuery = ['mode' => 'year', 'year' => $yearVal - 1];
            $nextQuery = ['mode' => 'year', 'year' => $yearVal + 1];
        } else {
            try {
                $from = Carbon::parse((string) $request->input('date', $dateVal))->startOfDay();
            } catch (\Throwable) {
                $from = $today->copy()->startOfDay();
            }
            $to = $from->copy()->endOfDay();
            $dateVal = $from->toDateString();
            $label = $from->isToday()
                ? 'Aujourd’hui ('.$from->format('d/m/Y').')'
                : $from->locale('fr')->isoFormat('dddd D MMMM YYYY');
            $prevQuery = ['mode' => 'day', 'date' => $from->copy()->subDay()->toDateString()];
            $nextQuery = ['mode' => 'day', 'date' => $from->copy()->addDay()->toDateString()];
        }

        $exportQuery = match ($mode) {
            'range' => ['mode' => 'range', 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'month' => ['mode' => 'month', 'month' => $monthVal],
            'year' => ['mode' => 'year', 'year' => $yearVal],
            default => ['mode' => 'day', 'date' => $dateVal],
        };

        return [
            'mode' => $mode,
            'from' => $from,
            'to' => $to,
            'label' => $label,
            'date' => $dateVal,
            'month' => $monthVal,
            'year' => $yearVal,
            'prev_query' => $prevQuery,
            'next_query' => $nextQuery,
            'export_query' => $exportQuery,
        ];
    }
}
