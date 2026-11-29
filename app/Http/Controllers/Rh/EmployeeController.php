<?php

namespace App\Http\Controllers\Rh;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\HrContract;
use App\Models\HrDocument;
use App\Models\HrEmployee;
use App\Models\User;
use App\Models\WorkRegime;
use App\Services\HrEmployeeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestion des dossiers salariés RH (Lot 1) : fiches, périodes d'emploi,
 * contrats, pièces justificatives privées et historique de carrière.
 */
class EmployeeController extends Controller
{
    public function __construct(private readonly HrEmployeeService $service) {}

    public function index(Request $request): View
    {
        $statut = (string) $request->query('status', '');
        $deptId = $request->query('department_id');
        $compte = (string) $request->query('account', '');
        $recherche = trim((string) $request->query('q', ''));

        $requete = HrEmployee::query()
            ->with(['department', 'user:id,name,email,is_active', 'currentPeriod', 'activeContract'])
            ->when($statut !== '' && array_key_exists($statut, HrEmployee::STATUTS), fn ($q) => $q->where('status', $statut))
            ->when($deptId !== null && $deptId !== '', fn ($q) => $q->where('department_id', (int) $deptId))
            ->when($compte === 'with', fn ($q) => $q->whereNotNull('user_id'))
            ->when($compte === 'without', fn ($q) => $q->whereNull('user_id'))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $terme = '%'.mb_strtolower($recherche).'%';
                $q->where(function ($sous) use ($terme): void {
                    $sous->whereRaw('LOWER(first_name) LIKE ?', [$terme])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$terme])
                        ->orWhereRaw('LOWER(matricule) LIKE ?', [$terme])
                        ->orWhereRaw('LOWER(job_title) LIKE ?', [$terme])
                        ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$terme]);
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name');

        $employees = $requete->paginate(20)->withQueryString();

        $stats = [
            'total' => HrEmployee::count(),
            'actifs' => HrEmployee::where('status', HrEmployee::STATUT_ACTIF)->count(),
            'sans_compte' => HrEmployee::whereNull('user_id')->count(),
            'sortis' => HrEmployee::where('status', HrEmployee::STATUT_SORTI)->count(),
        ];

        $departments = Department::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('rh.employees.index', compact('employees', 'stats', 'departments'));
    }

    public function create(): View
    {
        return view('rh.employees.create', $this->donneesFormulaire());
    }

    public function store(Request $request): RedirectResponse
    {
        $valide = $this->validerDossier($request);
        $employe = $this->service->creerDossier($valide, Auth::user());

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', "Dossier salarié créé : {$employe->fullName()} ({$employe->matricule}).");
    }

    public function show(HrEmployee $employe): View
    {
        $employe->load([
            'department',
            'workRegime',
            'user:id,name,email,is_active',
            'periods.department',
            'periods.createdBy:id,name',
            'periods.closedBy:id,name',
            'contracts.department',
            'contracts.createdBy:id,name',
            'documents.uploadedBy:id,name',
            'documents.replacedDocument:id,title,version',
            'histories.actor:id,name',
        ]);

        $departments = Department::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('rh.employees.show', compact('employe', 'departments'));
    }

    public function edit(HrEmployee $employe): View
    {
        return view('rh.employees.edit', $this->donneesFormulaire($employe) + ['employe' => $employe]);
    }

    public function update(Request $request, HrEmployee $employe): RedirectResponse
    {
        $valide = $this->validerDossier($request, $employe);
        $extra = $request->validate([
            'effective_at' => ['nullable', 'date'],
            'change_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $dateEffet = ! empty($extra['effective_at'])
            ? CarbonImmutable::parse((string) $extra['effective_at'])
            : CarbonImmutable::today();

        $this->service->mettreAJourDossier(
            $employe,
            $valide,
            $dateEffet,
            $extra['change_reason'] ?? null,
            Auth::user()
        );

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', 'Dossier salarié mis à jour et consigné dans l\'historique.');
    }

    public function destroy(HrEmployee $employe): RedirectResponse
    {
        $libelle = $employe->libelleCorbeille();
        $id = $employe->id;

        $employe->delete();

        AuditLog::record(
            Auth::id(),
            'rh_dossier_supprime',
            "Dossier RH mis à la corbeille : {$libelle}",
            'rh',
            ['employee_id' => $id]
        );

        return redirect()
            ->route('rh.dossiers.index')
            ->with('success', "Le dossier « {$libelle} » a été placé dans la corbeille.");
    }

    public function closePeriod(Request $request, HrEmployee $employe): RedirectResponse
    {
        $valide = $request->validate([
            'ended_at' => ['required', 'date'],
            'end_reason' => ['required', 'string', 'max:160'],
        ]);

        $this->service->cloturerPeriode(
            $employe,
            CarbonImmutable::parse((string) $valide['ended_at']),
            (string) $valide['end_reason'],
            Auth::user()
        );

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', 'Sortie enregistrée et période d\'emploi clôturée.');
    }

    public function reopenPeriod(Request $request, HrEmployee $employe): RedirectResponse
    {
        $valide = $request->validate([
            'started_at' => ['required', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_title' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->service->ouvrirNouvellePeriode($employe, $valide, Auth::user());

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', 'Nouvelle période d\'emploi ouverte sur la fiche salarié.');
    }

    public function storeContract(Request $request, HrEmployee $employe): RedirectResponse
    {
        $valide = $request->validate([
            'contract_type' => ['required', Rule::in(array_keys(HrContract::TYPES))],
            'reference' => ['nullable', 'string', 'max:80'],
            'job_title' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'effective_at' => ['nullable', 'date'],
            'base_salary_fcfa' => ['nullable', 'integer', 'min:0'],
            'replace_active_contract' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->service->ajouterContrat($employe, $valide, Auth::user());

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', 'Contrat enregistré dans le dossier salarié.');
    }

    public function storeDocument(Request $request, HrEmployee $employe): RedirectResponse
    {
        $estRemplacement = $request->filled('replaced_document_id');

        $valide = $request->validate([
            'type' => [$estRemplacement ? 'nullable' : 'required', Rule::in(array_keys(HrDocument::TYPES))],
            'title' => ['required', 'string', 'max:160'],
            'document_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'contract_id' => [
                'nullable', 'integer',
                Rule::exists('hr_contracts', 'id')->where('employee_id', $employe->id),
            ],
            'replaced_document_id' => [
                'nullable', 'integer',
                Rule::exists('hr_documents', 'id')->where('employee_id', $employe->id),
            ],
            'is_confidential' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', HrDocument::EXTENSIONS_AUTORISEES),
                'max:'.HrDocument::TAILLE_MAX_KO,
            ],
        ]);

        $valide['is_confidential'] = $request->boolean('is_confidential', true);

        $this->service->ajouterOuRemplacerPiece($employe, $request->file('file'), $valide, Auth::user());

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', $estRemplacement ? 'Nouvelle version de pièce enregistrée.' : 'Pièce classée dans le stockage privé.');
    }

    public function downloadDocument(HrEmployee $employe, HrDocument $document): StreamedResponse
    {
        if ($document->employee_id !== $employe->id) {
            abort(404);
        }

        $disque = Storage::disk($document->disk ?: 'local');
        if (! $disque->exists($document->path)) {
            abort(404, 'Fichier introuvable sur le stockage privé.');
        }

        AuditLog::record(
            Auth::id(),
            'rh_piece_telechargee',
            "Consultation / téléchargement pièce RH : {$document->title} (v{$document->version}) — {$employe->fullName()}",
            'rh',
            [
                'employee_id' => $employe->id,
                'document_id' => $document->id,
                'version' => $document->version,
            ]
        );

        return $disque->download($document->path, $document->original_name, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroyDocument(HrEmployee $employe, HrDocument $document): RedirectResponse
    {
        if ($document->employee_id !== $employe->id) {
            abort(404);
        }

        $titre = $document->libelleCorbeille();
        $document->delete();

        AuditLog::record(
            Auth::id(),
            'rh_piece_supprimee',
            "Pièce RH mise à la corbeille : {$titre} — {$employe->fullName()}",
            'rh',
            ['employee_id' => $employe->id, 'document_id' => $document->id]
        );

        return redirect()
            ->route('rh.dossiers.show', $employe)
            ->with('success', "La pièce « {$titre} » a été placée dans la corbeille.");
    }

    /** @return array<string, mixed> */
    private function donneesFormulaire(?HrEmployee $employe = null): array
    {
        $departments = Department::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $workRegimes = WorkRegime::query()->active()->dansLOrdre()->get();

        // Comptes staff non encore rattachés à une autre fiche salarié (sauf la fiche courante).
        $dejaLies = HrEmployee::query()
            ->whereNotNull('user_id')
            ->when($employe !== null, fn ($q) => $q->where('id', '!=', $employe->id))
            ->pluck('user_id');

        $availableUsers = User::query()
            ->whereNotIn('id', $dejaLies)
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('slug', ['customer_guest', 'support']))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'department_id', 'is_active']);

        return [
            'departments' => $departments,
            'workRegimes' => $workRegimes,
            'availableUsers' => $availableUsers,
            'suggestedMatricule' => $employe?->matricule ?? $this->service->genererProchainMatricule(),
        ];
    }

    /** @return array<string, mixed> */
    private function validerDossier(Request $request, ?HrEmployee $employe = null): array
    {
        return $request->validate([
            'matricule' => [
                $employe === null ? 'nullable' : 'required',
                'string',
                'max:40',
                Rule::unique('hr_employees', 'matricule')->ignore($employe?->id),
            ],
            'user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique('hr_employees', 'user_id')->ignore($employe?->id),
            ],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'work_regime_id' => ['nullable', 'integer', 'exists:work_regimes,id'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(array_keys(HrEmployee::GENRES))],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'national_id_number' => ['nullable', 'string', 'max:80'],
            'cnps_number' => ['nullable', 'string', 'max:80'],
            'personal_email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['required', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(array_keys(HrEmployee::STATUTS))],
            'hired_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
