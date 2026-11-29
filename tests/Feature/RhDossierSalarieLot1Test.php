<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\HrContract;
use App\Models\HrDocument;
use App\Models\HrEmployee;
use App\Models\HrEmployeeHistory;
use App\Models\HrEmploymentPeriod;
use App\Models\Role;
use App\Models\TrashEntry;
use App\Models\User;
use App\Support\DutySegregation;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    RoleCatalog::sync();
    activerModules(['rh']);
});

function utilisateurRh(string $role, ?Department $dept = null, string $nom = 'Agent Test'): User
{
    $user = User::factory()->create([
        'name' => $nom,
        'is_active' => true,
        'department_id' => $dept?->id,
    ]);
    $user->roles()->sync(Role::where('slug', $role)->pluck('id'));

    return $user->fresh();
}

test('sans le module rh activé, les routes RH et la tuile restent fermées', function () {
    activerModules([]);
    $rh = utilisateurRh('rh_manager');

    $this->actingAs($rh)->get(route('rh.dossiers.index'))->assertStatus(403);
    $this->actingAs($rh)->get(route('rh.mon_dossier.show'))->assertStatus(403);

    $dashboard = $this->actingAs($rh)->get(route('dashboard'))->assertOk();
    $tuiles = collect($dashboard->viewData('launcherGroups'))->pluck('id')->all();
    expect($tuiles)->not->toContain('rh');
});

test('avec le module rh activé, le responsable RH voit la tuile Ressources Humaines et un salarié voit Mon espace RH', function () {
    $rh = utilisateurRh('rh_manager');
    $receptionniste = utilisateurRh('reception');

    $pageRh = $this->actingAs($rh)->get(route('dashboard'))->assertOk();
    $tuilesRh = collect($pageRh->viewData('launcherGroups'))->keyBy('id');
    expect($tuilesRh->has('rh'))->toBeTrue()
        ->and($tuilesRh->get('rh')['title'])->toBe('Ressources Humaines');

    $pageEmp = $this->actingAs($receptionniste)->get(route('dashboard'))->assertOk();
    $tuilesEmp = collect($pageEmp->viewData('launcherGroups'))->keyBy('id');
    expect($tuilesEmp->has('rh'))->toBeTrue()
        ->and($tuilesEmp->get('rh')['title'])->toBe('Mon espace RH')
        ->and(parse_url($tuilesEmp->get('rh')['url'], PHP_URL_PATH))->toBe('/rh/mon-dossier');
});

test('le responsable RH crée un dossier salarié sans compte Wetchah et un dossier avec compte, avec matricule unique', function () {
    $rh = utilisateurRh('rh_manager', null, 'Clarisse RH');
    $reception = Department::where('code', 'REC')->sole();
    $agentCompte = utilisateurRh('reception', $reception, 'Aline Mvogo');

    // 1. Salarié sans compte Wetchah (ex. agent de sécurité)
    $this->actingAs($rh)->post(route('rh.dossiers.store'), [
        'matricule' => 'EMP-0099',
        'first_name' => 'Jean',
        'last_name' => 'Nkoa',
        'job_title' => 'Agent de sécurité',
        'department_id' => $reception->id,
        'hired_at' => '2026-11-01',
        'phone' => '670000111',
    ])->assertRedirect();

    $sansCompte = HrEmployee::where('matricule', 'EMP-0099')->sole();
    expect($sansCompte->user_id)->toBeNull()
        ->and($sansCompte->hasAccount())->toBeFalse()
        ->and($sansCompte->status)->toBe(HrEmployee::STATUT_ACTIF)
        ->and(HrEmploymentPeriod::where('employee_id', $sansCompte->id)->where('is_current', true)->count())->toBe(1)
        ->and(HrEmployeeHistory::where('employee_id', $sansCompte->id)->where('event_type', 'embauche')->count())->toBe(1);

    // 2. Doublon de matricule refusé
    $this->actingAs($rh)->post(route('rh.dossiers.store'), [
        'matricule' => 'EMP-0099',
        'first_name' => 'Paul',
        'last_name' => 'Biya',
        'job_title' => 'Veilleur',
    ])->assertSessionHasErrors('matricule');

    // 3. Salarié rattaché à un compte Wetchah (matricule auto-généré)
    $this->actingAs($rh)->post(route('rh.dossiers.store'), [
        'user_id' => $agentCompte->id,
        'first_name' => 'Aline',
        'last_name' => 'Mvogo',
        'job_title' => 'Réceptionniste',
        'department_id' => $reception->id,
        'hired_at' => '2026-11-10',
    ])->assertRedirect();

    $avecCompte = HrEmployee::where('user_id', $agentCompte->id)->sole();
    expect($avecCompte->matricule)->toStartWith('EMP-')
        ->and($agentCompte->fresh()->hrEmployee->id)->toBe($avecCompte->id);

    // 4. Impossible de lier un deuxième dossier au même compte Wetchah
    $this->actingAs($rh)->post(route('rh.dossiers.store'), [
        'user_id' => $agentCompte->id,
        'first_name' => 'Autre',
        'last_name' => 'Personne',
        'job_title' => 'Serveur',
    ])->assertSessionHasErrors('user_id');

    $this->actingAs($rh)->get(route('rh.dossiers.index', ['account' => 'without']))
        ->assertOk()
        ->assertSee('EMP-0099')
        ->assertDontSee($avecCompte->matricule);
});

test('les changements d affectation ont une date d effet et la sortie/retour gèrent les périodes sur la même fiche', function () {
    $rh = utilisateurRh('rh_manager');
    $rec = Department::where('code', 'REC')->sole();
    $hsk = Department::where('code', 'HSK')->sole();

    $this->actingAs($rh)->post(route('rh.dossiers.store'), [
        'matricule' => 'EMP-0200',
        'first_name' => 'Marc',
        'last_name' => 'Fosso',
        'job_title' => 'Bagagiste',
        'department_id' => $rec->id,
        'hired_at' => '2026-01-10',
    ])->assertRedirect();

    $employe = HrEmployee::where('matricule', 'EMP-0200')->sole();

    // Contrat actif avec salaire en FCFA converti en centimes entiers (zéro flottant)
    $this->actingAs($rh)->post(route('rh.dossiers.contrats.store', $employe), [
        'contract_type' => 'cdd',
        'reference' => 'CTR-2026-01',
        'job_title' => 'Bagagiste',
        'starts_at' => '2026-01-10',
        'ends_at' => '2026-10-31',
        'base_salary_fcfa' => 125000,
    ])->assertSessionHas('success');

    $contrat = HrContract::where('employee_id', $employe->id)->sole();
    expect($contrat->base_salary_cents)->toBe(12500000)
        ->and($contrat->baseSalaryFcfa())->toBe(125000);

    // Changement de poste et de service avec date d'effet
    $this->actingAs($rh)->put(route('rh.dossiers.update', $employe), [
        'matricule' => 'EMP-0200',
        'first_name' => 'Marc',
        'last_name' => 'Fosso',
        'job_title' => 'Équipier d\'étage',
        'department_id' => $hsk->id,
        'status' => HrEmployee::STATUT_ACTIF,
        'effective_at' => '2026-06-01',
        'change_reason' => 'Mutation interne',
    ])->assertRedirect();

    expect($employe->fresh()->department_id)->toBe($hsk->id)
        ->and(HrEmployeeHistory::where('employee_id', $employe->id)->where('event_type', 'affectation')->count())->toBe(1);

    // Sortie d'effectif : clôture la période et le contrat actif
    $this->actingAs($rh)->post(route('rh.dossiers.periodes.cloturer', $employe), [
        'ended_at' => '2026-10-31',
        'end_reason' => 'Fin de contrat CDD',
    ])->assertSessionHas('success');

    expect($employe->fresh()->status)->toBe(HrEmployee::STATUT_SORTI)
        ->and($employe->fresh()->left_at->toDateString())->toBe('2026-10-31')
        ->and($employe->periods()->where('is_current', true)->count())->toBe(0)
        ->and($contrat->fresh()->status)->toBe(HrContract::STATUT_CLOS);

    // Retour : ouvre une deuxième période sur la MÊME fiche salarié
    $this->actingAs($rh)->post(route('rh.dossiers.periodes.ouvrir', $employe), [
        'started_at' => '2026-11-15',
        'department_id' => $rec->id,
        'job_title' => 'Chasseur réception',
        'notes' => 'Réembauche haute saison',
    ])->assertSessionHas('success');

    expect($employe->fresh()->status)->toBe(HrEmployee::STATUT_ACTIF)
        ->and($employe->fresh()->left_at)->toBeNull()
        ->and($employe->periods()->count())->toBe(2)
        ->and($employe->periods()->where('is_current', true)->sole()->job_title)->toBe('Chasseur réception');
});

test('les pièces privées sont versionnées, remplacées, journalisées au téléchargement et protégées selon le rôle', function () {
    Storage::fake('local');

    $rh = utilisateurRh('rh_manager', null, 'Sophie RH');
    $controleur = utilisateurRh('controller', null, 'Audit');
    $reception = utilisateurRh('reception', null, 'Employé');

    $employe = HrEmployee::create([
        'matricule' => 'EMP-0300',
        'first_name' => 'Luc',
        'last_name' => 'Tamo',
        'job_title' => 'Cuisinier',
        'status' => HrEmployee::STATUT_ACTIF,
        'hired_at' => '2026-09-01',
    ]);

    // Upload v1 confidentiel
    $this->actingAs($rh)->post(route('rh.dossiers.pieces.store', $employe), [
        'type' => 'cni',
        'title' => 'Carte Nationale d\'Identité',
        'document_date' => '2026-09-01',
        'is_confidential' => true,
        'file' => UploadedFile::fake()->create('cni_v1.pdf', 120, 'application/pdf'),
    ])->assertSessionHas('success');

    $v1 = HrDocument::where('employee_id', $employe->id)->sole();
    expect($v1->version)->toBe(1)
        ->and($v1->is_current)->toBeTrue()
        ->and($v1->disk)->toBe('local')
        ->and($v1->uploaded_by)->toBe($rh->id);
    Storage::disk('local')->assertExists($v1->path);

    // Remplacement par v2
    $this->actingAs($rh)->post(route('rh.dossiers.pieces.store', $employe), [
        'replaced_document_id' => $v1->id,
        'title' => 'Carte Nationale d\'Identité (renouvelée)',
        'document_date' => '2026-11-20',
        'is_confidential' => true,
        'file' => UploadedFile::fake()->create('cni_v2.pdf', 150, 'application/pdf'),
    ])->assertSessionHas('success');

    $v2 = HrDocument::where('employee_id', $employe->id)->where('version', 2)->sole();
    expect($v1->fresh()->is_current)->toBeFalse()
        ->and($v2->is_current)->toBeTrue()
        ->and($v2->replaced_document_id)->toBe($v1->id);

    // Téléchargement autorisé pour RH + journalisé dans AuditLog
    $reponse = $this->actingAs($rh)->get(route('rh.dossiers.pieces.show', [$employe, $v2]));
    $reponse->assertOk();
    expect($reponse->headers->get('Cache-Control'))->toContain('no-store')
        ->and(AuditLog::where('event_type', 'rh_piece_telechargee')->exists())->toBeTrue();

    // Contrôleur et réceptionniste ne peuvent pas télécharger les pièces confidentielles RH
    $this->actingAs($controleur)->get(route('rh.dossiers.pieces.show', [$employe, $v2]))->assertSessionHas('access_denied_popup', true);
    $this->actingAs($reception)->get(route('rh.dossiers.pieces.show', [$employe, $v2]))->assertSessionHas('access_denied_popup', true);

    // Suppression d'une pièce -> Corbeille + déplacement du fichier privé
    $this->actingAs($rh)->delete(route('rh.dossiers.pieces.destroy', [$employe, $v2]))->assertSessionHas('success');
    expect(HrDocument::find($v2->id))->toBeNull()
        ->and(TrashEntry::where('table_name', 'hr_documents')->count())->toBe(1);
});

test('le portail salarié Mes infos n expose que le dossier propre et bloque les pièces confidentielles ou tierces', function () {
    Storage::fake('local');

    $rec = Department::where('code', 'REC')->sole();
    $aliceUser = utilisateurRh('reception', $rec, 'Alice');
    $bobUser = utilisateurRh('reception', $rec, 'Bob');

    $alice = HrEmployee::create([
        'matricule' => 'EMP-0401',
        'user_id' => $aliceUser->id,
        'department_id' => $rec->id,
        'first_name' => 'Alice',
        'last_name' => 'Ndi',
        'job_title' => 'Réceptionniste',
        'status' => HrEmployee::STATUT_ACTIF,
        'notes' => 'Note confidentielle RH à ne jamais exposer',
    ]);

    $bob = HrEmployee::create([
        'matricule' => 'EMP-0402',
        'user_id' => $bobUser->id,
        'department_id' => $rec->id,
        'first_name' => 'Bob',
        'last_name' => 'Manga',
        'job_title' => 'Réceptionniste nuit',
        'status' => HrEmployee::STATUT_ACTIF,
    ]);

    $pathPublic = UploadedFile::fake()->create('attestation.pdf', 50, 'application/pdf')->store('rh/employees/'.$alice->id, 'local');
    $pathConf = UploadedFile::fake()->create('sanction.pdf', 50, 'application/pdf')->store('rh/employees/'.$alice->id, 'local');
    $pathBob = UploadedFile::fake()->create('bob.pdf', 50, 'application/pdf')->store('rh/employees/'.$bob->id, 'local');

    $docVisible = HrDocument::create([
        'employee_id' => $alice->id, 'type' => 'attestation_cnps', 'title' => 'Attestation de travail',
        'version' => 1, 'is_current' => true, 'is_confidential' => false, 'disk' => 'local',
        'path' => $pathPublic, 'original_name' => 'attestation.pdf', 'size_bytes' => 50,
    ]);
    $docConfidentiel = HrDocument::create([
        'employee_id' => $alice->id, 'type' => 'justificatif', 'title' => 'Avertissement interne',
        'version' => 1, 'is_current' => true, 'is_confidential' => true, 'disk' => 'local',
        'path' => $pathConf, 'original_name' => 'sanction.pdf', 'size_bytes' => 50,
    ]);
    $docBob = HrDocument::create([
        'employee_id' => $bob->id, 'type' => 'attestation_cnps', 'title' => 'Document de Bob',
        'version' => 1, 'is_current' => true, 'is_confidential' => false, 'disk' => 'local',
        'path' => $pathBob, 'original_name' => 'bob.pdf', 'size_bytes' => 50,
    ]);

    $this->actingAs($aliceUser)->get(route('rh.mon_dossier.show'))
        ->assertOk()
        ->assertSee('EMP-0401')
        ->assertSee('Attestation de travail')
        ->assertDontSee('Avertissement interne')
        ->assertDontSee('Note confidentielle RH à ne jamais exposer');

    $this->actingAs($aliceUser)->get(route('rh.mon_dossier.pieces.show', $docVisible))->assertOk();
    $this->actingAs($aliceUser)->get(route('rh.mon_dossier.pieces.show', $docConfidentiel))->assertForbidden();
    $this->actingAs($aliceUser)->get(route('rh.mon_dossier.pieces.show', $docBob))->assertForbidden();
});

test('la séparation des tâches interdit le cumul Responsable RH et Contrôleur de gestion', function () {
    $conflits = DutySegregation::conflictsFor(['rh_manager', 'controller']);
    expect($conflits)->not->toBeEmpty();
});

test('tous les écrans RH du Lot 1 se rendent sans erreur', function () {
    $rh = utilisateurRh('rh_manager');
    $employe = HrEmployee::create([
        'matricule' => 'EMP-0500',
        'first_name' => 'Pauline',
        'last_name' => 'Atangana',
        'job_title' => 'Gouvernante',
        'status' => HrEmployee::STATUT_ACTIF,
        'hired_at' => '2026-10-01',
    ]);

    $this->actingAs($rh)->get(route('rh.dossiers.index'))->assertOk()->assertSee('EMP-0500');
    $this->actingAs($rh)->get(route('rh.dossiers.create'))->assertOk()->assertSee('Nouveau dossier salarié');
    $this->actingAs($rh)->get(route('rh.dossiers.show', $employe))->assertOk()->assertSee('Pauline Atangana');
    $this->actingAs($rh)->get(route('rh.dossiers.edit', $employe))->assertOk()->assertSee('Traçabilité du changement');
    $this->actingAs($rh)->get(route('rh.mon_dossier.show'))->assertOk()->assertSee('Portail salarié');
});
