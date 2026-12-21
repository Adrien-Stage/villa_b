<?php

namespace App\Http\Controllers\Reprise;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RecoveryAttachment;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Services\Reprise\RepriseCaseService;
use App\Services\Reprise\ReprisePreviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecoveryCaseController extends Controller
{
    public function __construct(
        private readonly RepriseCaseService $cases,
        private readonly ReprisePreviewService $preview,
    ) {}

    public function index(Request $request): View
    {
        $query = RecoveryCase::query()
            ->with(['createdBy', 'closedBy'])
            ->withCount([
                'items',
                'items as draft_count' => fn ($q) => $q->where('status', RecoveryItem::STATUS_DRAFT),
                'items as conflict_count' => fn ($q) => $q->whereIn('status', [RecoveryItem::STATUS_CONFLICT, RecoveryItem::STATUS_MATCHED_EXISTING]),
                'items as ready_count' => fn ($q) => $q->where('status', RecoveryItem::STATUS_READY),
                'items as applied_count' => fn ($q) => $q->whereIn('status', [RecoveryItem::STATUS_APPLIED, RecoveryItem::STATUS_ARCHIVED]),
            ])
            ->latest('id');

        if ($type = $request->string('type')->toString()) {
            $query->where('type', $type);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($search = trim($request->string('search')->toString())) {
            $query->where(fn ($q) => $q
                ->where('reference', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('source_system', 'like', "%{$search}%"));
        }

        $dossiers = $query->paginate(20)->withQueryString();
        $stats = [
            'total' => RecoveryCase::count(),
            'migration' => RecoveryCase::where('type', RecoveryCase::TYPE_MIGRATION)->count(),
            'outage' => RecoveryCase::where('type', RecoveryCase::TYPE_OUTAGE)->count(),
            'open' => RecoveryCase::whereIn('status', [RecoveryCase::STATUS_DRAFT, RecoveryCase::STATUS_IN_PROGRESS])->count(),
        ];

        return view('reprise.cases.index', compact('dossiers', 'stats'));
    }

    public function create(): View
    {
        return view('reprise.cases.create', [
            'types' => RecoveryCase::TYPES,
            'services' => RecoveryCase::SERVICES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'type' => ['required', 'in:migration,outage'],
            'source_system' => ['nullable', 'string', 'max:120'],
            'cutover_at' => ['nullable', 'date'],
            'period_start_at' => ['nullable', 'date'],
            'period_end_at' => ['nullable', 'date', 'after_or_equal:period_start_at'],
            'services' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reference_totals' => ['nullable', 'array'],
            'reference_totals.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $dossier = $this->cases->createCase($validated, Auth::user());

        return redirect()
            ->route('reprise.dossiers.show', $dossier)
            ->with('success', "Dossier {$dossier->reference} ouvert.");
    }

    public function show(Request $request, RecoveryCase $dossier): View
    {
        $dossier->load(['createdBy', 'closedBy', 'registers.createdBy', 'attachments.uploadedBy']);

        $itemsQuery = $dossier->items()
            ->with(['enteredBy', 'validatedBy', 'appliedBy'])
            ->latest('id');

        if ($service = $request->string('service')->toString()) {
            $itemsQuery->where('service', $service);
        }
        if ($status = $request->string('status')->toString()) {
            $itemsQuery->where('status', $status);
        }
        if ($docType = $request->string('document_type')->toString()) {
            $itemsQuery->where('document_type', $docType);
        }

        $items = $itemsQuery->paginate(25)->withQueryString();
        $previewSummary = $this->preview->previewCase($dossier, false);
        $importPreview = session("reprise.import.{$dossier->id}");

        $auditLogs = AuditLog::query()
            ->where('module', 'reprise')
            ->latest('id')
            ->limit(25)
            ->get();

        return view('reprise.cases.show', [
            'dossier' => $dossier,
            'items' => $items,
            'previewSummary' => $previewSummary,
            'importPreview' => $importPreview,
            'auditLogs' => $auditLogs,
            'services' => RecoveryCase::SERVICES,
            'documentTypes' => RecoveryItem::DOCUMENT_TYPES,
            'cashHandlings' => RecoveryItem::CASH_HANDLINGS,
        ]);
    }

    public function close(Request $request, RecoveryCase $dossier): RedirectResponse
    {
        $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->cases->closeCase($dossier, Auth::user(), $request->input('notes'));

            return back()->with('success', "Dossier {$dossier->reference} clôturé.");
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(RecoveryCase $dossier): RedirectResponse
    {
        if ($dossier->items()->where('status', RecoveryItem::STATUS_APPLIED)->exists()) {
            return back()->with('error', 'Impossible de supprimer un dossier contenant des pièces déjà intégrées en base.');
        }

        $reference = $dossier->reference;
        $dossier->delete();

        AuditLog::record(
            Auth::id(),
            'reprise_delete',
            "Mise à la corbeille du dossier de reprise {$reference}",
            'reprise',
            ['recovery_case_id' => $dossier->id, 'reference' => $reference]
        );

        return redirect()
            ->route('reprise.dossiers.index')
            ->with('success', "Dossier {$reference} déplacé vers la corbeille.");
    }

    public function storeRegister(Request $request, RecoveryCase $dossier): RedirectResponse
    {
        $validated = $request->validate([
            'service' => ['required', 'string', 'max:40'],
            'source_name' => ['required', 'string', 'max:120'],
            'series_code' => ['nullable', 'string', 'max:40'],
            'expected_start_number' => ['nullable', 'integer', 'min:1'],
            'expected_end_number' => ['nullable', 'integer', 'min:1'],
            'expected_count' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->cases->addRegister($dossier, $validated, Auth::user());

            return back()->with('success', 'Carnet papier enregistré.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function storeAttachment(Request $request, RecoveryCase $dossier): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', RecoveryAttachment::EXTENSIONS_AUTORISEES), 'max:'.RecoveryAttachment::TAILLE_MAX_KO],
            'title' => ['nullable', 'string', 'max:160'],
            'recovery_item_id' => ['nullable', 'integer'],
        ]);

        $item = ! empty($validated['recovery_item_id'])
            ? $dossier->items()->find($validated['recovery_item_id'])
            : null;

        try {
            $this->cases->storeAttachment(
                $request->file('file'),
                Auth::user(),
                $dossier,
                $item,
                $validated['title'] ?? null
            );

            return back()->with('success', 'Justificatif privé enregistré en stockage sécurisé.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function downloadAttachment(RecoveryCase $dossier, RecoveryAttachment $justificatif): BinaryFileResponse
    {
        if ((int) $justificatif->recovery_case_id !== (int) $dossier->id) {
            abort(404);
        }

        if (! Storage::disk($justificatif->disk)->exists($justificatif->path)) {
            abort(404, 'Fichier justificatif introuvable.');
        }

        AuditLog::record(
            Auth::id(),
            'reprise_download',
            "Téléchargement du justificatif privé « {$justificatif->original_name} » ({$dossier->reference})",
            'reprise',
            ['recovery_attachment_id' => $justificatif->id, 'recovery_case_id' => $dossier->id]
        );

        return response()->download(
            Storage::disk($justificatif->disk)->path($justificatif->path),
            $justificatif->original_name,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function destroyAttachment(RecoveryCase $dossier, RecoveryAttachment $justificatif): RedirectResponse
    {
        if ((int) $justificatif->recovery_case_id !== (int) $dossier->id) {
            abort(404);
        }

        $this->cases->deleteAttachment($justificatif, Auth::user());

        return back()->with('success', 'Justificatif déplacé vers la corbeille.');
    }

    public function report(RecoveryCase $dossier): View
    {
        $dossier->load(['createdBy', 'closedBy', 'registers']);
        $previewSummary = $this->preview->previewCase($dossier, false);
        $items = $dossier->items()->with(['enteredBy', 'validatedBy', 'appliedBy'])->orderBy('service')->orderBy('id')->get();

        return view('reprise.cases.report', [
            'dossier' => $dossier,
            'items' => $items,
            'previewSummary' => $previewSummary,
            'services' => RecoveryCase::SERVICES,
        ]);
    }

    public function export(RecoveryCase $dossier): StreamedResponse
    {
        $items = $dossier->items()->with(['enteredBy', 'appliedBy'])->orderBy('id')->get();

        AuditLog::record(
            Auth::id(),
            'reprise_export',
            "Export CSV du dossier de reprise {$dossier->reference}",
            'reprise',
            ['recovery_case_id' => $dossier->id, 'rows' => $items->count()]
        );

        return response()->streamDownload(function () use ($items): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Service', 'Type', 'Référence', 'Date métier', 'Montant FCFA', 'Statut', 'Cible', 'Auteur papier', 'Saisisseur', 'Intégrateur'], ';');
            foreach ($items as $item) {
                fputcsv($out, [
                    $item->id,
                    RecoveryCase::SERVICES[$item->service] ?? $item->service,
                    $item->documentTypeLabel(),
                    $item->external_reference,
                    $item->business_date?->toDateString(),
                    number_format($item->amount_cents / 100, 0, '.', ''),
                    $item->statusLabel(),
                    $item->target_model_type ? class_basename($item->target_model_type).'#'.$item->target_model_id : '',
                    $item->paper_author_name,
                    $item->enteredBy?->name,
                    $item->appliedBy?->name,
                ], ';');
            }
            fclose($out);
        }, "rapport-reprise-{$dossier->reference}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
