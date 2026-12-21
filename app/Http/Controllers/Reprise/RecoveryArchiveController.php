<?php

namespace App\Http\Controllers\Reprise;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RecoveryArchive;
use App\Models\RecoveryAttachment;
use App\Services\Reprise\RepriseCaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecoveryArchiveController extends Controller
{
    public function __construct(
        private readonly RepriseCaseService $cases,
    ) {}

    public function index(Request $request): View
    {
        $query = RecoveryArchive::query()
            ->with(['recoveryCase', 'archivedBy'])
            ->latest('document_date')
            ->latest('id');

        $this->applyFilters($query, $request);

        return view('reprise.archive.index', [
            'archives' => $query->paginate(25)->withQueryString(),
            'types' => RecoveryArchive::TYPES,
        ]);
    }

    public function show(RecoveryArchive $archive): View
    {
        $archive->load(['recoveryCase', 'archivedBy']);

        return view('reprise.archive.show', [
            'archive' => $archive,
            'types' => RecoveryArchive::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:50'],
            'source_origin' => ['nullable', 'string', 'max:80'],
            'document_date' => ['required', 'date'],
            'external_number' => ['required', 'string', 'max:120'],
            'third_party_name' => ['nullable', 'string', 'max:160'],
            'total_fcfa' => ['nullable', 'numeric', 'min:0'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', RecoveryAttachment::EXTENSIONS_AUTORISEES), 'max:'.RecoveryAttachment::TAILLE_MAX_KO],
        ]);

        try {
            $archive = DB::transaction(function () use ($request, $validated): RecoveryArchive {
                $case = $this->cases->getOrCreateStandaloneArchiveCase(Auth::user());

                $disk = null;
                $path = null;
                $orig = null;
                if ($request->hasFile('file')) {
                    $file = $request->file('file');
                    $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
                    $disk = 'local';
                    $path = $file->storeAs("reprise/archive/{$case->id}", Str::uuid().'.'.$ext, 'local');
                    $orig = mb_substr($file->getClientOriginalName(), 0, 255);
                }

                $totalCents = isset($validated['total_fcfa']) ? (int) round(((float) $validated['total_fcfa']) * 100) : 0;

                return RecoveryArchive::create([
                    'recovery_case_id' => $case->id,
                    'source_origin' => $validated['source_origin'] ?? 'archive_manuelle',
                    'document_type' => $validated['document_type'],
                    'external_number' => trim($validated['external_number']),
                    'document_date' => $validated['document_date'],
                    'third_party_name' => $validated['third_party_name'] ?? null,
                    'total_cents' => $totalCents,
                    'paid_cents' => $totalCents,
                    'payment_status' => 'paid',
                    'lines_summary' => ! empty($validated['summary']) ? [$validated['summary']] : null,
                    'disk' => $disk,
                    'attachment_path' => $path,
                    'original_filename' => $orig,
                    'archived_by' => Auth::id(),
                ]);
            });

            AuditLog::record(
                Auth::id(),
                'reprise_archive_created',
                "Archivage historique en lecture seule : {$archive->external_number}",
                'reprise',
                ['recovery_archive_id' => $archive->id, 'external_number' => $archive->external_number]
            );

            return redirect()
                ->route('reprise.archive.show', $archive)
                ->with('success', 'Document classé dans l’archive historique (sans impact sur les soldes actuels).');
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function attachment(RecoveryArchive $archive): BinaryFileResponse
    {
        $disk = $archive->disk ?: 'local';
        if (! $archive->attachment_path || ! Storage::disk($disk)->exists($archive->attachment_path)) {
            abort(404, 'Aucun justificatif rattaché.');
        }

        AuditLog::record(
            Auth::id(),
            'reprise_archive_download',
            "Consultation du justificatif d'archive « {$archive->original_filename} »",
            'reprise',
            ['recovery_archive_id' => $archive->id]
        );

        return response()->download(
            Storage::disk($disk)->path($archive->attachment_path),
            $archive->original_filename ?: ('archive-'.$archive->id),
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function export(Request $request): StreamedResponse
    {
        $query = RecoveryArchive::query()->latest('document_date');
        $this->applyFilters($query, $request);
        $rows = $query->get();

        AuditLog::record(
            Auth::id(),
            'reprise_archive_export',
            'Export CSV de l’archive historique de reprise',
            'reprise',
            ['rows' => $rows->count()]
        );

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Type', 'Origine', 'Numéro', 'Tiers', 'Montant FCFA'], ';');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->document_date?->toDateString(),
                    $row->typeLabel(),
                    $row->source_origin,
                    $row->external_number,
                    $row->third_party_name,
                    number_format($row->total_cents / 100, 0, '.', ''),
                ], ';');
            }
            fclose($out);
        }, 'archive-historique-reprise.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function applyFilters($query, Request $request): void
    {
        if ($type = $request->string('document_type')->toString()) {
            $query->where('document_type', $type);
        }
        if ($from = $request->string('date_from')->toString()) {
            $query->whereDate('document_date', '>=', $from);
        }
        if ($to = $request->string('date_to')->toString()) {
            $query->whereDate('document_date', '<=', $to);
        }
        if ($q = trim($request->string('q')->toString())) {
            $query->where(fn ($sub) => $sub
                ->where('external_number', 'like', "%{$q}%")
                ->orWhere('third_party_name', 'like', "%{$q}%")
                ->orWhere('source_origin', 'like', "%{$q}%"));
        }
    }
}
