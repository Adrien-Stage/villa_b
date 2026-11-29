<?php

namespace App\Http\Controllers\Rh;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\HrDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portail salarié (Lot 1 — « Mes infos ») : chaque collaborateur muni d'un
 * compte Wetchah consulte son dossier RH visible, ses périodes d'emploi, ses
 * contrats et les pièces non confidentielles mises à sa disposition.
 */
class EmployeePortalController extends Controller
{
    public function show(): View
    {
        $user = Auth::user();
        $employe = $user->hrEmployee()
            ->with([
                'department',
                'workRegime',
                'periods.department',
                'contracts.department',
                'documents' => fn ($q) => $q->where('is_confidential', false)->where('is_current', true),
            ])
            ->first();

        return view('rh.portal.show', compact('employe', 'user'));
    }

    public function downloadDocument(HrDocument $document): StreamedResponse
    {
        $user = Auth::user();
        $employe = $user->hrEmployee;

        if ($employe === null || $document->employee_id !== $employe->id || $document->is_confidential) {
            abort(403, 'Accès refusé à cette pièce justificative.');
        }

        $disque = Storage::disk($document->disk ?: 'local');
        if (! $disque->exists($document->path)) {
            abort(404, 'Fichier introuvable sur le stockage privé.');
        }

        AuditLog::record(
            $user->id,
            'rh_portail_piece_telechargee',
            "Téléchargement portail salarié : {$document->title} (v{$document->version})",
            'rh',
            ['employee_id' => $employe->id, 'document_id' => $document->id]
        );

        return $disque->download($document->path, $document->original_name, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
