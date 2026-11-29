<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\HrContract;
use App\Models\HrDocument;
use App\Models\HrEmployee;
use App\Models\HrEmployeeHistory;
use App\Models\HrEmploymentPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orchestration métier du Lot 1 RH : dossiers salariés, périodes d'emploi,
 * contrats, pièces confidentielles sur stockage privé et piste d'audit.
 */
class HrEmployeeService
{
    public function genererProchainMatricule(): string
    {
        $maxId = (int) HrEmployee::max('id');
        $compteur = $maxId + 1;

        do {
            $candidat = sprintf('EMP-%04d', $compteur);
            $compteur++;
        } while (HrEmployee::where('matricule', $candidat)->exists());

        return $candidat;
    }

    /**
     * Crée un dossier salarié, ouvre sa première période d'emploi et trace
     * l'embauche dans l'historique et le journal d'audit.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creerDossier(array $donnees, User $acteur): HrEmployee
    {
        return DB::transaction(function () use ($donnees, $acteur): HrEmployee {
            $matricule = trim((string) ($donnees['matricule'] ?? ''));
            if ($matricule === '') {
                $matricule = $this->genererProchainMatricule();
            }

            $dateEmbauche = ! empty($donnees['hired_at'])
                ? CarbonImmutable::parse((string) $donnees['hired_at'])
                : CarbonImmutable::today();

            $employe = HrEmployee::create([
                'matricule' => $matricule,
                'user_id' => ($donnees['user_id'] ?? null) ?: null,
                'department_id' => ($donnees['department_id'] ?? null) ?: null,
                'work_regime_id' => ($donnees['work_regime_id'] ?? null) ?: null,
                'first_name' => trim((string) $donnees['first_name']),
                'last_name' => trim((string) $donnees['last_name']),
                'gender' => ($donnees['gender'] ?? null) ?: null,
                'birth_date' => ($donnees['birth_date'] ?? null) ?: null,
                'birth_place' => ($donnees['birth_place'] ?? null) ?: null,
                'nationality' => ($donnees['nationality'] ?? null) ?: null,
                'national_id_number' => ($donnees['national_id_number'] ?? null) ?: null,
                'cnps_number' => ($donnees['cnps_number'] ?? null) ?: null,
                'personal_email' => ($donnees['personal_email'] ?? null) ?: null,
                'phone' => ($donnees['phone'] ?? null) ?: null,
                'address' => ($donnees['address'] ?? null) ?: null,
                'emergency_contact_name' => ($donnees['emergency_contact_name'] ?? null) ?: null,
                'emergency_contact_phone' => ($donnees['emergency_contact_phone'] ?? null) ?: null,
                'job_title' => trim((string) $donnees['job_title']),
                'status' => ($donnees['status'] ?? null) ?: HrEmployee::STATUT_ACTIF,
                'hired_at' => $dateEmbauche->toDateString(),
                'notes' => ($donnees['notes'] ?? null) ?: null,
                'created_by' => $acteur->id,
                'updated_by' => $acteur->id,
            ]);

            HrEmploymentPeriod::create([
                'employee_id' => $employe->id,
                'department_id' => $employe->department_id,
                'job_title' => $employe->job_title,
                'started_at' => $dateEmbauche->toDateString(),
                'is_current' => $employe->status !== HrEmployee::STATUT_SORTI,
                'ended_at' => $employe->status === HrEmployee::STATUT_SORTI ? $dateEmbauche->toDateString() : null,
                'created_by' => $acteur->id,
            ]);

            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_EMBAUCHE,
                'effective_at' => $dateEmbauche->toDateString(),
                'summary' => "Ouverture du dossier salarié ({$employe->job_title})",
                'new_values' => [
                    'matricule' => $employe->matricule,
                    'job_title' => $employe->job_title,
                    'department_id' => $employe->department_id,
                    'status' => $employe->status,
                    'user_id' => $employe->user_id,
                ],
                'actor_id' => $acteur->id,
            ]);

            AuditLog::record(
                $acteur->id,
                'rh_dossier_cree',
                "Dossier RH créé : {$employe->fullName()} ({$employe->matricule})",
                'rh',
                ['employee_id' => $employe->id, 'matricule' => $employe->matricule]
            );

            return $employe;
        });
    }

    /**
     * Met à jour les informations du dossier et journalise les changements
     * structurés (affectation, poste, statut, liaison de compte) avec date d'effet.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function mettreAJourDossier(
        HrEmployee $employe,
        array $donnees,
        CarbonImmutable $dateEffet,
        ?string $motif,
        User $acteur
    ): HrEmployee {
        return DB::transaction(function () use ($employe, $donnees, $dateEffet, $motif, $acteur): HrEmployee {
            $nouveauStatut = $donnees['status'] ?? $employe->status;
            if ($nouveauStatut === HrEmployee::STATUT_SORTI && $employe->status !== HrEmployee::STATUT_SORTI) {
                throw ValidationException::withMessages([
                    'status' => 'Utilisez l\'action « Enregistrer une sortie » pour clôturer la période d\'emploi.',
                ]);
            }
            if ($employe->status === HrEmployee::STATUT_SORTI && $nouveauStatut !== HrEmployee::STATUT_SORTI) {
                throw ValidationException::withMessages([
                    'status' => 'Utilisez l\'action « Ouvrir une nouvelle période (Retour) » pour réintégrer un salarié sorti.',
                ]);
            }

            $ancien = [
                'department_id' => $employe->department_id,
                'work_regime_id' => $employe->work_regime_id,
                'job_title' => $employe->job_title,
                'status' => $employe->status,
                'user_id' => $employe->user_id,
                'matricule' => $employe->matricule,
            ];

            $employe->fill([
                'matricule' => trim((string) $donnees['matricule']),
                'user_id' => ($donnees['user_id'] ?? null) ?: null,
                'department_id' => ($donnees['department_id'] ?? null) ?: null,
                'work_regime_id' => ($donnees['work_regime_id'] ?? null) ?: null,
                'first_name' => trim((string) $donnees['first_name']),
                'last_name' => trim((string) $donnees['last_name']),
                'gender' => ($donnees['gender'] ?? null) ?: null,
                'birth_date' => ($donnees['birth_date'] ?? null) ?: null,
                'birth_place' => ($donnees['birth_place'] ?? null) ?: null,
                'nationality' => ($donnees['nationality'] ?? null) ?: null,
                'national_id_number' => ($donnees['national_id_number'] ?? null) ?: null,
                'cnps_number' => ($donnees['cnps_number'] ?? null) ?: null,
                'personal_email' => ($donnees['personal_email'] ?? null) ?: null,
                'phone' => ($donnees['phone'] ?? null) ?: null,
                'address' => ($donnees['address'] ?? null) ?: null,
                'emergency_contact_name' => ($donnees['emergency_contact_name'] ?? null) ?: null,
                'emergency_contact_phone' => ($donnees['emergency_contact_phone'] ?? null) ?: null,
                'job_title' => trim((string) $donnees['job_title']),
                'status' => $nouveauStatut,
                'hired_at' => ($donnees['hired_at'] ?? null) ?: $employe->hired_at,
                'notes' => ($donnees['notes'] ?? null) ?: null,
                'updated_by' => $acteur->id,
            ]);
            $employe->save();

            $this->journaliserChangementsDossier($employe, $ancien, $dateEffet, $motif, $acteur);

            AuditLog::record(
                $acteur->id,
                'rh_dossier_modifie',
                "Dossier RH modifié : {$employe->fullName()} ({$employe->matricule})",
                'rh',
                ['employee_id' => $employe->id, 'effective_at' => $dateEffet->toDateString()]
            );

            return $employe->fresh();
        });
    }

    /**
     * Clôture la période d'emploi active et les contrats actifs lors d'une sortie.
     */
    public function cloturerPeriode(
        HrEmployee $employe,
        CarbonImmutable $dateSortie,
        string $motif,
        User $acteur
    ): HrEmploymentPeriod {
        return DB::transaction(function () use ($employe, $dateSortie, $motif, $acteur): HrEmploymentPeriod {
            $periode = $employe->periods()->where('is_current', true)->first();

            if ($periode === null) {
                throw ValidationException::withMessages([
                    'ended_at' => 'Aucune période d\'emploi active à clôturer pour ce salarié.',
                ]);
            }

            if ($dateSortie->lessThan($periode->started_at)) {
                throw ValidationException::withMessages([
                    'ended_at' => 'La date de sortie ne peut pas précéder la date de début de la période d\'emploi.',
                ]);
            }

            $periode->update([
                'ended_at' => $dateSortie->toDateString(),
                'end_reason' => trim($motif),
                'is_current' => false,
                'closed_by' => $acteur->id,
            ]);

            $employe->contracts()
                ->where('status', HrContract::STATUT_ACTIF)
                ->each(function (HrContract $contrat) use ($dateSortie): void {
                    $contrat->update([
                        'status' => HrContract::STATUT_CLOS,
                        'ends_at' => $contrat->ends_at ?? $dateSortie->toDateString(),
                    ]);
                });

            $ancienStatut = $employe->status;
            $employe->update([
                'status' => HrEmployee::STATUT_SORTI,
                'left_at' => $dateSortie->toDateString(),
                'updated_by' => $acteur->id,
            ]);

            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_SORTIE,
                'effective_at' => $dateSortie->toDateString(),
                'summary' => "Sortie d'effectif : {$motif}",
                'old_values' => ['status' => $ancienStatut],
                'new_values' => ['status' => HrEmployee::STATUT_SORTI, 'ended_at' => $dateSortie->toDateString()],
                'reason' => $motif,
                'actor_id' => $acteur->id,
            ]);

            AuditLog::record(
                $acteur->id,
                'rh_sortie_enregistree',
                "Sortie RH : {$employe->fullName()} ({$employe->matricule})",
                'rh',
                ['employee_id' => $employe->id, 'ended_at' => $dateSortie->toDateString(), 'reason' => $motif]
            );

            return $periode->fresh();
        });
    }

    /**
     * Ouvre une nouvelle période d'emploi sur la même fiche lors d'un retour.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function ouvrirNouvellePeriode(HrEmployee $employe, array $donnees, User $acteur): HrEmploymentPeriod
    {
        return DB::transaction(function () use ($employe, $donnees, $acteur): HrEmploymentPeriod {
            if ($employe->periods()->where('is_current', true)->exists()) {
                throw ValidationException::withMessages([
                    'started_at' => 'Une période d\'emploi est déjà en cours pour ce salarié.',
                ]);
            }

            $dateDebut = CarbonImmutable::parse((string) $donnees['started_at']);
            $derniere = $employe->periods()->first();
            if ($derniere?->ended_at !== null && $dateDebut->lessThan($derniere->ended_at)) {
                throw ValidationException::withMessages([
                    'started_at' => 'La nouvelle période doit commencer à compter ou après la date de sortie précédente.',
                ]);
            }

            $deptId = ! empty($donnees['department_id']) ? (int) $donnees['department_id'] : $employe->department_id;
            $poste = trim((string) ($donnees['job_title'] ?? $employe->job_title));

            $periode = HrEmploymentPeriod::create([
                'employee_id' => $employe->id,
                'department_id' => $deptId,
                'job_title' => $poste,
                'started_at' => $dateDebut->toDateString(),
                'is_current' => true,
                'notes' => ($donnees['notes'] ?? null) ?: null,
                'created_by' => $acteur->id,
            ]);

            $employe->update([
                'department_id' => $deptId,
                'job_title' => $poste,
                'status' => HrEmployee::STATUT_ACTIF,
                'left_at' => null,
                'updated_by' => $acteur->id,
            ]);

            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_RETOUR,
                'effective_at' => $dateDebut->toDateString(),
                'summary' => "Nouvelle période d'emploi : {$poste}",
                'new_values' => [
                    'department_id' => $deptId,
                    'job_title' => $poste,
                    'status' => HrEmployee::STATUT_ACTIF,
                ],
                'reason' => ($donnees['notes'] ?? null) ?: null,
                'actor_id' => $acteur->id,
            ]);

            AuditLog::record(
                $acteur->id,
                'rh_retour_enregistre',
                "Nouvelle période RH : {$employe->fullName()} ({$employe->matricule})",
                'rh',
                ['employee_id' => $employe->id, 'started_at' => $dateDebut->toDateString()]
            );

            return $periode;
        });
    }

    /**
     * Enregistre un nouveau contrat ou avenant (montant converti sans flottant).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function ajouterContrat(HrEmployee $employe, array $donnees, User $acteur): HrContract
    {
        return DB::transaction(function () use ($employe, $donnees, $acteur): HrContract {
            $periode = $employe->periods()->where('is_current', true)->first();
            $remplacerActif = ! empty($donnees['replace_active_contract']);

            if ($remplacerActif) {
                $employe->contracts()
                    ->where('status', HrContract::STATUT_ACTIF)
                    ->update(['status' => HrContract::STATUT_REMPLACE]);
            }

            $salaireFcfa = isset($donnees['base_salary_fcfa']) && $donnees['base_salary_fcfa'] !== ''
                ? (int) $donnees['base_salary_fcfa']
                : null;
            $salaireCentimes = $salaireFcfa !== null ? $salaireFcfa * 100 : null;

            $dateEffet = ! empty($donnees['effective_at'])
                ? CarbonImmutable::parse((string) $donnees['effective_at'])
                : CarbonImmutable::parse((string) $donnees['starts_at']);

            $contrat = HrContract::create([
                'employee_id' => $employe->id,
                'employment_period_id' => $periode?->id,
                'contract_type' => $donnees['contract_type'],
                'reference' => ($donnees['reference'] ?? null) ?: null,
                'job_title' => trim((string) $donnees['job_title']),
                'department_id' => ($donnees['department_id'] ?? null) ?: $employe->department_id,
                'starts_at' => $donnees['starts_at'],
                'ends_at' => ($donnees['ends_at'] ?? null) ?: null,
                'effective_at' => $dateEffet->toDateString(),
                'base_salary_cents' => $salaireCentimes,
                'status' => HrContract::STATUT_ACTIF,
                'notes' => ($donnees['notes'] ?? null) ?: null,
                'created_by' => $acteur->id,
            ]);

            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_CONTRAT,
                'effective_at' => $dateEffet->toDateString(),
                'summary' => "Contrat {$contrat->typeLabel()} : {$contrat->job_title}",
                'new_values' => [
                    'contract_type' => $contrat->contract_type,
                    'reference' => $contrat->reference,
                    'job_title' => $contrat->job_title,
                    'starts_at' => $contrat->starts_at?->toDateString(),
                    'ends_at' => $contrat->ends_at?->toDateString(),
                ],
                'actor_id' => $acteur->id,
            ]);

            AuditLog::record(
                $acteur->id,
                'rh_contrat_cree',
                "Contrat RH ({$contrat->typeLabel()}) : {$employe->fullName()}",
                'rh',
                ['employee_id' => $employe->id, 'contract_id' => $contrat->id]
            );

            return $contrat;
        });
    }

    /**
     * Dépose ou remplace une pièce justificative dans le stockage privé (disque local).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function ajouterOuRemplacerPiece(
        HrEmployee $employe,
        UploadedFile $fichier,
        array $donnees,
        User $acteur
    ): HrDocument {
        $ancien = null;
        if (! empty($donnees['replaced_document_id'])) {
            $ancien = HrDocument::where('employee_id', $employe->id)
                ->findOrFail((int) $donnees['replaced_document_id']);
        }

        $extension = strtolower($fichier->getClientOriginalExtension() ?: $fichier->guessExtension() ?: 'bin');
        $dossier = "rh/employees/{$employe->id}";
        $nomStocke = Str::uuid()->toString().'.'.$extension;
        $chemin = $fichier->storeAs($dossier, $nomStocke, 'local');

        if ($chemin === false) {
            throw ValidationException::withMessages([
                'file' => 'Impossible d\'enregistrer la pièce sur le stockage privé.',
            ]);
        }

        try {
            return DB::transaction(function () use ($employe, $fichier, $donnees, $acteur, $ancien, $chemin): HrDocument {
                $version = $ancien !== null ? $ancien->version + 1 : 1;

                if ($ancien !== null) {
                    $ancien->update(['is_current' => false]);
                }

                $piece = HrDocument::create([
                    'employee_id' => $employe->id,
                    'contract_id' => ($donnees['contract_id'] ?? null) ?: $ancien?->contract_id,
                    'replaced_document_id' => $ancien?->id,
                    'type' => $ancien ? $ancien->type : $donnees['type'],
                    'title' => trim((string) ($donnees['title'] ?? $ancien?->title)),
                    'document_date' => ($donnees['document_date'] ?? null) ?: now()->toDateString(),
                    'expires_at' => ($donnees['expires_at'] ?? null) ?: null,
                    'version' => $version,
                    'is_current' => true,
                    'is_confidential' => array_key_exists('is_confidential', $donnees)
                        ? (bool) $donnees['is_confidential']
                        : ($ancien ? $ancien->is_confidential : true),
                    'disk' => 'local',
                    'path' => $chemin,
                    'original_name' => $fichier->getClientOriginalName(),
                    'mime_type' => $fichier->getClientMimeType(),
                    'size_bytes' => (int) $fichier->getSize(),
                    'uploaded_by' => $acteur->id,
                    'notes' => ($donnees['notes'] ?? null) ?: null,
                ]);

                $actionLibelle = $ancien !== null
                    ? "Remplacement pièce « {$piece->title} » (v{$piece->version})"
                    : "Ajout pièce « {$piece->title} » (v{$piece->version})";

                HrEmployeeHistory::create([
                    'employee_id' => $employe->id,
                    'event_type' => HrEmployeeHistory::EVENT_PIECE,
                    'effective_at' => CarbonImmutable::today()->toDateString(),
                    'summary' => $actionLibelle,
                    'new_values' => [
                        'document_id' => $piece->id,
                        'type' => $piece->type,
                        'version' => $piece->version,
                    ],
                    'actor_id' => $acteur->id,
                ]);

                AuditLog::record(
                    $acteur->id,
                    $ancien !== null ? 'rh_piece_remplacee' : 'rh_piece_ajoutee',
                    "{$actionLibelle} — {$employe->fullName()}",
                    'rh',
                    ['employee_id' => $employe->id, 'document_id' => $piece->id, 'version' => $piece->version]
                );

                return $piece;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($chemin);
            throw $e;
        }
    }

    /**
     * Journalise l'affectation, le poste, le statut ou le lien compte si modifiés.
     *
     * @param  array<string, mixed>  $ancien
     */
    private function journaliserChangementsDossier(
        HrEmployee $employe,
        array $ancien,
        CarbonImmutable $dateEffet,
        ?string $motif,
        User $acteur
    ): void {
        $periodeActive = $employe->periods()->where('is_current', true)->first();

        if ($ancien['department_id'] !== $employe->department_id || $ancien['job_title'] !== $employe->job_title) {
            $ancienDept = $ancien['department_id'] ? Department::find($ancien['department_id'])?->name : 'Aucun';
            $nouveauDept = $employe->department_id ? Department::find($employe->department_id)?->name : 'Aucun';

            if ($periodeActive !== null) {
                $periodeActive->update([
                    'department_id' => $employe->department_id,
                    'job_title' => $employe->job_title,
                ]);
            }

            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_AFFECTATION,
                'effective_at' => $dateEffet->toDateString(),
                'summary' => "Affectation : {$ancien['job_title']} ({$ancienDept}) → {$employe->job_title} ({$nouveauDept})",
                'old_values' => ['department_id' => $ancien['department_id'], 'job_title' => $ancien['job_title']],
                'new_values' => ['department_id' => $employe->department_id, 'job_title' => $employe->job_title],
                'reason' => $motif,
                'actor_id' => $acteur->id,
            ]);
        }

        if ($ancien['status'] !== $employe->status) {
            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_STATUT,
                'effective_at' => $dateEffet->toDateString(),
                'summary' => 'Statut : '.(HrEmployee::STATUTS[$ancien['status']] ?? $ancien['status']).' → '.$employe->statusLabel(),
                'old_values' => ['status' => $ancien['status']],
                'new_values' => ['status' => $employe->status],
                'reason' => $motif,
                'actor_id' => $acteur->id,
            ]);
        }

        if ($ancien['user_id'] !== $employe->user_id) {
            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_LIAISON_COMPTE,
                'effective_at' => $dateEffet->toDateString(),
                'summary' => $employe->user_id !== null
                    ? "Compte Wetchah associé (#{$employe->user_id})"
                    : 'Compte Wetchah dissocié du dossier salarié',
                'old_values' => ['user_id' => $ancien['user_id']],
                'new_values' => ['user_id' => $employe->user_id],
                'reason' => $motif,
                'actor_id' => $acteur->id,
            ]);
        }

        if ($ancien['department_id'] === $employe->department_id
            && $ancien['job_title'] === $employe->job_title
            && $ancien['status'] === $employe->status
            && $ancien['user_id'] === $employe->user_id) {
            HrEmployeeHistory::create([
                'employee_id' => $employe->id,
                'event_type' => HrEmployeeHistory::EVENT_FICHE,
                'effective_at' => $dateEffet->toDateString(),
                'summary' => 'Mise à jour des informations administratives du dossier',
                'reason' => $motif,
                'actor_id' => $acteur->id,
            ]);
        }
    }
}
