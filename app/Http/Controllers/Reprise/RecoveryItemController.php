<?php

namespace App\Http\Controllers\Reprise;

use App\Http\Controllers\Controller;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Services\Reprise\RepriseApplicationService;
use App\Services\Reprise\RepriseImportService;
use App\Services\Reprise\ReprisePreviewService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class RecoveryItemController extends Controller
{
    public function __construct(
        private readonly RepriseImportService $imports,
        private readonly ReprisePreviewService $preview,
        private readonly RepriseApplicationService $application,
    ) {}

    public function store(Request $request, RecoveryCase $dossier): RedirectResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string'],
            'service' => ['nullable', 'string', 'max:40'],
            'recovery_register_id' => ['nullable', 'integer'],
            'external_reference' => ['required', 'string', 'max:120'],
            'business_date' => ['required', 'date'],
            'real_occurred_at' => ['nullable', 'date'],
            'amount_fcfa' => ['nullable', 'numeric', 'min:0'],
            'deposit_fcfa' => ['nullable', 'numeric', 'min:0'],
            'cash_handling' => ['nullable', 'string', 'max:40'],
            'paper_author_name' => ['nullable', 'string', 'max:120'],
            'payload' => ['nullable', 'array'],
        ]);

        try {
            $item = $this->imports->buildManualItem($dossier, $validated, Auth::user());

            $message = in_array($item->status, [RecoveryItem::STATUS_CONFLICT, RecoveryItem::STATUS_MATCHED_EXISTING], true)
                ? "Pièce {$item->external_reference} enregistrée en conflit/rapprochement pour arbitrage."
                : "Brouillon {$item->external_reference} enregistré.";

            return back()->with($item->status !== RecoveryItem::STATUS_DRAFT ? 'warning' : 'success', $message);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function importPreview(Request $request, RecoveryCase $dossier): RedirectResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
        ]);

        try {
            $analysis = $this->imports->analyzeUploadedFile(
                $request->file('file'),
                $dossier,
                $validated['document_type']
            );
            session(["reprise.import.{$dossier->id}" => $analysis]);

            $s = $analysis['summary'];

            return back()->with(
                'success',
                "Aperçu d'import prêt : {$s['total']} ligne(s) lue(s) — {$s['ready']} prête(s), {$s['duplicate_same_hash']} doublon(s) ignoré(s), {$s['conflict']} conflit(s), {$s['already_exists']} déjà en base."
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Erreur de lecture du fichier : '.$e->getMessage());
        }
    }

    public function importCommit(RecoveryCase $dossier): RedirectResponse
    {
        $analysis = session("reprise.import.{$dossier->id}");
        if (! is_array($analysis) || empty($analysis['rows'])) {
            return back()->with('error', 'Aucun aperçu d’import en attente. Analysez d’abord un fichier CSV/XLSX.');
        }

        $result = $this->imports->commitAnalyzedRows($dossier, $analysis['rows'], Auth::user());
        session()->forget("reprise.import.{$dossier->id}");

        return back()->with(
            'success',
            "Import brouillon terminé : {$result['created']} brouillon(s) créé(s), {$result['conflicts']} conflit(s), {$result['skipped']} doublon(s) ignoré(s)."
        );
    }

    public function preview(RecoveryCase $dossier): RedirectResponse
    {
        $summary = $this->preview->previewCase($dossier, true);

        return back()->with(
            $summary['blocking_count'] > 0 ? 'warning' : 'success',
            "Contrôle à blanc exécuté : {$summary['blocking_count']} erreur(s) bloquante(s), {$summary['warning_count']} avertissement(s)."
        );
    }

    public function resolve(Request $request, RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        $this->ensureBelongs($dossier, $piece);
        $validated = $request->validate([
            'resolution' => ['required', 'in:cancel,keep_draft'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->application->resolveConflict($piece, $validated['resolution'], Auth::user(), $validated['notes'] ?? null);

            return back()->with('success', "Conflit arbitré sur {$piece->external_reference}.");
        } catch (AuthorizationException|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function validateItem(RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        $this->ensureBelongs($dossier, $piece);

        try {
            $this->application->validateItem($piece, Auth::user());

            return back()->with('success', "Pièce {$piece->external_reference} prête pour intégration.");
        } catch (AuthorizationException|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function apply(RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        return $this->executeApply($dossier, $piece);
    }

    public function applyFinancial(RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        return $this->executeApply($dossier, $piece);
    }

    public function applyBatch(RecoveryCase $dossier): RedirectResponse
    {
        $res = $this->application->applyValidatedBatch($dossier, Auth::user());
        $msg = "{$res['applied']} pièce(s) intégrée(s) avec succès.";
        if ($res['errors'] !== []) {
            $msg .= ' Erreurs : '.implode(' | ', array_slice($res['errors'], 0, 5));

            return back()->with('warning', $msg);
        }

        return back()->with('success', $msg);
    }

    public function cancel(RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        $this->ensureBelongs($dossier, $piece);

        try {
            $this->application->cancelItem($piece, Auth::user());

            return back()->with('success', "Pièce {$piece->external_reference} annulée.");
        } catch (AuthorizationException|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function executeApply(RecoveryCase $dossier, RecoveryItem $piece): RedirectResponse
    {
        $this->ensureBelongs($dossier, $piece);

        try {
            $applied = $this->application->applyItem($piece, Auth::user());

            return back()->with(
                'success',
                "Pièce {$applied->external_reference} intégrée ({$applied->target_model_type}#{$applied->target_model_id})."
            );
        } catch (AuthorizationException|InvalidArgumentException|\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function ensureBelongs(RecoveryCase $dossier, RecoveryItem $piece): void
    {
        if ((int) $piece->recovery_case_id !== (int) $dossier->id) {
            abort(404);
        }
    }
}
