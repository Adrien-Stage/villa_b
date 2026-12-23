<?php

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\NightAudit;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LedgerService;
use App\Support\TenantModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * Le grand livre est un module activable par établissement : sans lui, toutes
 * ses routes répondent 403. On l'active pour ce fichier, et un test dédié
 * vérifie qu'il bloque bien quand il est absent.
 */
beforeEach(function () {
    $prop = new ReflectionProperty(TenantModules::class, 'enabled');
    $prop->setAccessible(true);
    $prop->setValue(null, ['ledger']);
});

/** Comptable connecté — le rôle qui pilote le module. */
function comptable(): User
{
    // firstOrCreate : un test peut appeler ce helper plusieurs fois, il ne
    // doit pas buter sur l'unicité de l'adresse.
    $user = User::firstOrCreate(
        ['email' => 'comptable@test.cm'],
        [
            'name' => 'Comptable',
            'password' => bcrypt('secret'),
            'role' => 'accountant',
            'is_active' => true,
        ]
    );

    // roles:sync a livré le catalogue ; on rattache par le pivot.
    $role = Role::where('slug', 'accountant')->first();
    if ($role && ! $user->roles()->where('roles.id', $role->id)->exists()) {
        $user->roles()->attach($role->id, ['level' => 'write']);
    }

    return $user;
}

function ecritureType(?Carbon $date = null): JournalEntry
{
    return app(LedgerService::class)->post(
        Journal::SALES,
        $date ?? Carbon::parse('2026-06-15'),
        'Nuitée chambre 12',
        [
            ['account' => Account::CLIENTS, 'debit' => 1_192_500],
            ['account' => Account::REVENUE_ACCOMMODATION, 'credit' => 1_000_000, 'center' => 'hebergement'],
            ['account' => Account::VAT_COLLECTED, 'credit' => 192_500],
        ]
    );
}

// ── Accès ───────────────────────────────────────────────────────────────────

test('le module est fermé aux visiteurs non connectés', function () {
    $this->get(route('accounting.ledger.index'))->assertRedirect(route('login'));
});

test('le module désactivé ferme le grand livre, sans toucher à la caisse', function () {
    $prop = new ReflectionProperty(TenantModules::class, 'enabled');
    $prop->setAccessible(true);
    $prop->setValue(null, []);

    $comptable = comptable();

    // Le garde-fou vaut aussi pour l'accès direct par URL, pas seulement pour
    // le masquage du lien.
    $this->actingAs($comptable)->get(route('accounting.ledger.index'))->assertForbidden();
    $this->actingAs($comptable)->get(route('accounting.ledger.balance'))->assertForbidden();

    // La comptabilité de caisse ne dépend pas du module : elle reste ouverte.
    $this->actingAs($comptable)->get(route('accounting.index'))
        ->assertOk()
        ->assertDontSee(route('accounting.ledger.index'));
});

test('un réceptionniste n’accède pas à la comptabilité générale', function () {
    $user = User::create([
        'name' => 'Réception', 'email' => 'rec@test.cm', 'password' => bcrypt('x'),
        'role' => 'reception', 'is_active' => true,
    ]);

    // EnsureRoleAccess redirige avec un message plutôt que de renvoyer 403 :
    // le 403 est réservé aux requêtes AJAX, qui affichent le popup.
    $this->actingAs($user)
        ->get(route('accounting.ledger.index'))
        ->assertRedirect()
        ->assertSessionHas('access_denied_popup', true);

    $this->actingAs($user)
        ->getJson(route('accounting.ledger.index'))
        ->assertForbidden();
});

// ── Les écrans répondent ────────────────────────────────────────────────────

test('tous les écrans du grand livre s’ouvrent', function () {
    ecritureType();
    $this->actingAs(comptable());

    foreach ([
        'accounting.ledger.index',
        'accounting.ledger.balance',
        'accounting.ledger.general',
        'accounting.ledger.journals',
        'accounting.ledger.accounts',
        'accounting.ledger.periods',
        'accounting.ledger.opening',
        'accounting.ledger.night_audit',
    ] as $route) {
        $this->get(route($route))->assertOk();
    }
});

test('le module s’ouvre même sans aucune écriture', function () {
    $this->actingAs(comptable());

    $this->get(route('accounting.ledger.index'))->assertOk();
    $this->get(route('accounting.ledger.balance'))->assertOk();
    $this->get(route('accounting.ledger.general'))->assertOk();
    $this->get(route('accounting.ledger.night_audit'))->assertOk();
});

test('la clôture d’une journée se déclenche depuis l’écran', function () {
    ecritureType(Carbon::parse('2026-06-15'));

    $this->actingAs(comptable())
        ->post(route('accounting.ledger.night_audit.run'), ['date' => '2026-06-15'])
        ->assertRedirect();

    expect(NightAudit::isClosed(Carbon::parse('2026-06-15')))->toBeTrue();
});

test('clôturer deux fois la même journée est refusé avec un message', function () {
    ecritureType(Carbon::parse('2026-06-15'));

    $this->actingAs(comptable())->post(route('accounting.ledger.night_audit.run'), ['date' => '2026-06-15']);

    $this->actingAs(comptable())
        ->post(route('accounting.ledger.night_audit.run'), ['date' => '2026-06-15'])
        ->assertSessionHas('error');
});

// ── Balance ─────────────────────────────────────────────────────────────────

test('la balance affiche les comptes mouvementés et s’équilibre', function () {
    ecritureType();

    $response = $this->actingAs(comptable())
        ->get(route('accounting.ledger.balance', ['from' => '2026-01-01', 'to' => '2026-12-31']));

    $response->assertOk()
        ->assertSee(Account::CLIENTS)
        ->assertSee(Account::REVENUE_ACCOMMODATION)
        ->assertSee('équilibrée');

    $totaux = $response->viewData('totaux');
    expect($totaux['debit'])->toBe($totaux['credit']);
});

// ── Grand livre ─────────────────────────────────────────────────────────────

test('le grand livre d’un compte présente son solde progressif', function () {
    ecritureType();

    $response = $this->actingAs(comptable())->get(route('accounting.ledger.general', [
        'compte' => Account::CLIENTS,
        'from' => '2026-01-01',
        'to' => '2026-12-31',
    ]));

    $response->assertOk();

    $detail = $response->viewData('detail');
    expect($detail['opening'])->toBe(0);
    expect($detail['debit'])->toBe(1_192_500);
    expect($detail['closing'])->toBe(1_192_500);
    expect($detail['lines'])->toHaveCount(1);
});

// ── Contre-passation depuis l'écran ─────────────────────────────────────────

test('une écriture se contre-passe depuis sa fiche, avec un motif', function () {
    $entry = ecritureType();

    $this->actingAs(comptable())
        ->post(route('accounting.ledger.entry.reverse', $entry), ['reason' => 'Erreur de chambre'])
        ->assertRedirect();

    expect($entry->fresh()->isReversed())->toBeTrue();
});

test('une contre-passation sans motif est refusée', function () {
    $entry = ecritureType();

    $this->actingAs(comptable())
        ->post(route('accounting.ledger.entry.reverse', $entry), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($entry->fresh()->isReversed())->toBeFalse();
});

// ── Périodes ────────────────────────────────────────────────────────────────

test('une période se verrouille depuis l’écran des périodes', function () {
    $entry = ecritureType();
    $periode = $entry->period;

    $this->actingAs(comptable())
        ->post(route('accounting.ledger.periods.lock', $periode))
        ->assertRedirect();

    expect($periode->fresh()->isLocked())->toBeTrue();
});

test('un exercice s’ouvre avec ses douze périodes', function () {
    $this->actingAs(comptable())
        ->post(route('accounting.ledger.years.open'), ['year' => 2027])
        ->assertRedirect();

    $exercice = FiscalYear::where('label', 'Exercice 2027')->first();
    expect($exercice)->not->toBeNull();
    expect($exercice->periods()->count())->toBe(12);
});

test('seul le comptable voit le bouton et peut déverrouiller une période verrouillée', function () {
    $entry = ecritureType();
    $periode = $entry->period;
    $accountant = comptable();
    app(LedgerService::class)->lockPeriod($periode);

    $this->actingAs($accountant)
        ->get(route('accounting.ledger.periods'))
        ->assertOk()
        ->assertSee('Déverrouiller');

    foreach (['manager', 'controller', 'admin'] as $roleSlug) {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => ucfirst($roleSlug)]);
        $user = User::factory()->create(['role' => $roleSlug, 'is_active' => true]);
        $user->roles()->sync([$role->id]);

        if (in_array($roleSlug, ['manager', 'admin'], true)) {
            $this->actingAs($user)
                ->get(route('accounting.ledger.periods'))
                ->assertOk()
                ->assertDontSee('Confirmer le déverrouillage');
        } else {
            $this->actingAs($user)
                ->getJson(route('accounting.ledger.periods'))
                ->assertForbidden();
        }

        $this->actingAs($user)
            ->postJson(route('accounting.ledger.periods.unlock', $periode), [
                'reason' => 'Tentative non autorisée',
            ])
            ->assertForbidden();
    }

    expect($periode->fresh()->isLocked())->toBeTrue();
});

test('le comptable déverrouille une période avec motif pour passer une contre-passation cut-off puis la reverrouille', function () {
    $entry = ecritureType(Carbon::parse('2026-06-10'));
    $periode = $entry->period;
    $accountant = comptable();
    app(LedgerService::class)->lockPeriod($periode);

    // Tant que la période est verrouillée, une contre-passation datée dans la période est refusée
    $this->actingAs($accountant)
        ->from(route('accounting.ledger.entry', $entry))
        ->post(route('accounting.ledger.entry.reverse', $entry), [
            'date' => '2026-06-15',
            'reason' => 'Contre-passation sur période verrouillée',
        ])
        ->assertSessionHas('error');

    // Motif trop court -> refusé
    $this->actingAs($accountant)
        ->from(route('accounting.ledger.periods'))
        ->post(route('accounting.ledger.periods.unlock', $periode), [
            'reason' => 'ok',
        ])
        ->assertSessionHasErrors('reason');

    // Déverrouillage exceptionnel par le comptable
    $this->actingAs($accountant)
        ->post(route('accounting.ledger.periods.unlock', $periode), [
            'reason' => 'Contre-passation cut-off — régularisation juin 2026',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $periode->refresh();
    expect($periode->isLocked())->toBeFalse()
        ->and($periode->unlocked_at)->not->toBeNull()
        ->and($periode->unlocked_by)->toBe($accountant->id)
        ->and($periode->unlock_reason)->toBe('Contre-passation cut-off — régularisation juin 2026');

    expect(AuditLog::where('event_type', 'ledger_period_unlocked')->count())->toBe(1);

    // La contre-passation cut-off datée du 15/06/2026 passe désormais
    $this->actingAs($accountant)
        ->post(route('accounting.ledger.entry.reverse', $entry), [
            'date' => '2026-06-15',
            'reason' => 'Cut-off juin 2026',
        ])
        ->assertRedirect();

    expect($entry->fresh()->isReversed())->toBeTrue();

    // Reverrouillage après régularisation
    $this->actingAs($accountant)
        ->post(route('accounting.ledger.periods.lock', $periode))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($periode->fresh()->isLocked())->toBeTrue();
});

test('une période appartenant à un exercice clos ne peut pas être déverrouillée', function () {
    $entry = ecritureType(Carbon::parse('2026-06-10'));
    $periode = $entry->period;
    $accountant = comptable();

    app(LedgerService::class)->lockPeriod($periode);
    $periode->fiscalYear->update(['closed_at' => now()]);

    $this->actingAs($accountant)
        ->get(route('accounting.ledger.periods'))
        ->assertOk()
        ->assertSee('Exercice clos — archive définitive')
        ->assertDontSee('Confirmer le déverrouillage');

    $this->actingAs($accountant)
        ->from(route('accounting.ledger.periods'))
        ->post(route('accounting.ledger.periods.unlock', $periode), [
            'reason' => 'Tentative sur exercice clos',
        ])
        ->assertSessionHas('error');

    expect($periode->fresh()->isLocked())->toBeTrue();
});

test('cliquer sur un mois déverrouillé depuis les périodes redirige vers les écritures de ce mois uniquement', function () {
    $mayEntry = ecritureType(Carbon::parse('2026-05-12'));
    $juneEntry = app(LedgerService::class)->post(
        Journal::SALES,
        Carbon::parse('2026-06-18'),
        'Vente spécifique juin 2026',
        [
            ['account' => Account::CLIENTS, 'debit' => 250_000],
            ['account' => Account::REVENUE_ACCOMMODATION, 'credit' => 250_000],
        ],
    );

    $mayPeriod = $mayEntry->period;
    $junePeriod = $juneEntry->period;
    $accountant = comptable();

    app(LedgerService::class)->lockPeriod($mayPeriod);

    $juneUrl = route('accounting.ledger.journals', [
        'from' => $junePeriod->starts_on->toDateString(),
        'to' => $junePeriod->ends_on->toDateString(),
    ]);
    $mayUrl = route('accounting.ledger.journals', [
        'from' => $mayPeriod->starts_on->toDateString(),
        'to' => $mayPeriod->ends_on->toDateString(),
    ]);

    $this->actingAs($accountant)
        ->get(route('accounting.ledger.periods'))
        ->assertOk()
        ->assertSee($juneUrl)
        ->assertDontSee($mayUrl);

    $this->actingAs($accountant)
        ->get($juneUrl)
        ->assertOk()
        ->assertSee('01/06/2026 – 30/06/2026')
        ->assertSee('Vente spécifique juin 2026')
        ->assertDontSee($mayEntry->label)
        ->assertSee('Tout l’exercice');
});

// ── À-nouveaux ──────────────────────────────────────────────────────────────

test('la reprise des à-nouveaux enregistre une écriture équilibrée', function () {
    $exercice = FiscalYear::openYear(2026);

    $this->actingAs(comptable())->post(route('accounting.ledger.opening.store'), [
        'fiscal_year_id' => $exercice->id,
        'lines' => [
            ['account' => Account::BANK,    'debit' => 50_000, 'credit' => 0],
            ['account' => '101000',         'debit' => 0,      'credit' => 50_000],
        ],
    ])->assertRedirect(route('accounting.ledger.balance'));

    expect($exercice->fresh()->hasOpeningBalance())->toBeTrue();

    // Saisie en francs, stockage en centimes.
    $ligne = JournalEntryLine::where('account_code', Account::BANK)->first();
    expect($ligne->debit)->toBe(5_000_000);
});

test('une balance d’ouverture déséquilibrée est refusée', function () {
    $exercice = FiscalYear::openYear(2026);

    $this->actingAs(comptable())->post(route('accounting.ledger.opening.store'), [
        'fiscal_year_id' => $exercice->id,
        'lines' => [
            ['account' => Account::BANK, 'debit' => 50_000, 'credit' => 0],
            ['account' => '101000',      'debit' => 0,      'credit' => 30_000],
        ],
    ])->assertSessionHas('error');

    expect($exercice->fresh()->hasOpeningBalance())->toBeFalse();
});

// ── Comptabilité auxiliaire ─────────────────────────────────────────────────

test('l’écran des tiers s’ouvre sur le compte clients', function () {
    ecritureType();

    $this->actingAs(comptable())
        ->get(route('accounting.ledger.auxiliary'))
        ->assertOk()
        ->assertSee(Account::CLIENTS);
});

test('la balance âgée s’affiche', function () {
    ecritureType();

    $this->actingAs(comptable())
        ->get(route('accounting.ledger.aged'))
        ->assertOk()
        ->assertSee('Balance âgée');
});

test('le grand livre d’un tiers refuse un type d’auxiliaire inconnu', function () {
    ecritureType();

    // Le type vient de l'URL : il ne doit jamais servir à instancier
    // n'importe quelle classe de l'application.
    $this->actingAs(comptable())
        ->get(route('accounting.ledger.auxiliary.ledger', [
            'compte' => Account::CLIENTS,
            'type' => User::class,
            'id' => 1,
        ]))
        ->assertForbidden();
});

test('un lettrage à une seule ligne est rejeté par la validation', function () {
    $entry = ecritureType();
    $ligne = $entry->lines->firstWhere('account_code', Account::CLIENTS);

    $this->actingAs(comptable())
        ->from(route('accounting.ledger.auxiliary'))
        ->post(route('accounting.ledger.reconcile'), ['lines' => [$ligne->id]])
        ->assertSessionHasErrors('lines');
});

test('le lettrage automatique signale l’absence de rapprochement', function () {
    ecritureType();

    $this->actingAs(comptable())
        ->from(route('accounting.ledger.auxiliary'))
        ->post(route('accounting.ledger.reconcile.auto'), ['compte' => Account::CLIENTS])
        ->assertSessionHas('error');
});

// ── Fournisseurs et retenues à la source ────────────────────────────────────

test('les écrans fournisseurs s’ouvrent', function () {
    $this->actingAs(comptable())->get(route('accounting.ledger.suppliers'))->assertOk();
    $this->actingAs(comptable())->get(route('accounting.ledger.suppliers.create'))->assertOk();
    $this->actingAs(comptable())->get(route('accounting.ledger.withholding'))->assertOk();
});

test('la saisie d’une facture fournisseur produit son écriture', function () {
    $tenant = Tenant::firstOrCreate(['id' => 1], ['name' => 'Hôtel test', 'slug' => 'hotel-test']);
    $tenant->update(['settings' => ['taxes' => ['withholding_rules' => ['services' => [
        'basis_points' => 500, 'starts_on' => '2026-01-01', 'legal_reference' => 'Référence fixture',
    ]]]]]);

    $fournisseur = Supplier::create([
        'name' => 'Établissements Mbarga', 'email' => 'mbarga@test.cm', 'is_active' => true,
    ]);

    $this->actingAs(comptable())->post(route('accounting.ledger.suppliers.store'), [
        'supplier_id' => $fournisseur->id,
        'number' => 'FA-2026-0142',
        'invoice_date' => '2026-06-15',
        'charge_account' => '601000',
        'label' => 'Approvisionnement économat',
        // Saisie en francs.
        'amount_ttc' => 11_925,
        'withholding_type' => SupplierInvoice::WITHHOLDING_SERVICES,
    ])->assertRedirect(route('accounting.ledger.suppliers'));

    $facture = SupplierInvoice::first();

    expect($facture->amount_ttc)->toBe(1_192_500);
    expect($facture->isPosted())->toBeTrue();
    expect($facture->net_payable)->toBeLessThan($facture->amount_ttc);
});

test('une référence déjà saisie pour ce fournisseur est refusée', function () {
    $fournisseur = Supplier::create([
        'name' => 'Fournisseur', 'email' => 'f@test.cm', 'is_active' => true,
    ]);

    $payload = [
        'supplier_id' => $fournisseur->id,
        'number' => 'FA-DOUBLON',
        'invoice_date' => '2026-06-15',
        'charge_account' => '601000',
        'label' => 'Achat',
        'amount_ttc' => 5_000,
    ];

    $this->actingAs(comptable())->post(route('accounting.ledger.suppliers.store'), $payload)->assertRedirect();

    // La double saisie doublerait la charge et la dette : elle s'arrête ici.
    $this->actingAs(comptable())
        ->from(route('accounting.ledger.suppliers.create'))
        ->post(route('accounting.ledger.suppliers.store'), $payload)
        ->assertSessionHas('error');

    expect(SupplierInvoice::count())->toBe(1);
});

// ── Analytique (classe 9) ───────────────────────────────────────────────────

test('les écrans analytiques s’ouvrent', function () {
    ecritureType();

    $this->actingAs(comptable())->get(route('accounting.ledger.analytic'))->assertOk();
    $this->actingAs(comptable())->get(route('accounting.ledger.analytic.margins'))->assertOk();
});

test('le reflet analytique se produit depuis l’écran', function () {
    ecritureType(Carbon::parse('2026-06-15'));

    // Une charge, sinon il n'y a rien à refléter.
    app(LedgerService::class)->post(
        Journal::PURCHASES,
        Carbon::parse('2026-06-15'),
        'Achat',
        [
            ['account' => '601000', 'debit' => 400_000, 'center' => 'restaurant'],
            ['account' => Account::SUPPLIERS, 'credit' => 400_000],
        ]
    );

    $this->actingAs(comptable())
        ->from(route('accounting.ledger.analytic'))
        ->post(route('accounting.ledger.analytic.mirror'), [
            'from' => '2026-06-01',
            'to' => '2026-06-30',
        ])
        ->assertSessionHas('success');

    $reflet = JournalEntry::where('schema', 'like', 'analytic_mirror%')->with('lines')->first();

    expect($reflet)->not->toBeNull();
    expect($reflet->isBalanced())->toBeTrue();
});

test('refléter deux fois la même période est refusé', function () {
    app(LedgerService::class)->post(
        Journal::PURCHASES,
        Carbon::parse('2026-06-15'),
        'Achat',
        [
            ['account' => '601000', 'debit' => 400_000],
            ['account' => Account::SUPPLIERS, 'credit' => 400_000],
        ]
    );

    $payload = ['from' => '2026-06-01', 'to' => '2026-06-30'];

    $this->actingAs(comptable())->post(route('accounting.ledger.analytic.mirror'), $payload);

    $this->actingAs(comptable())
        ->from(route('accounting.ledger.analytic'))
        ->post(route('accounting.ledger.analytic.mirror'), $payload)
        ->assertSessionHas('error');
});

// ── Navigation ──────────────────────────────────────────────────────────────

test('la comptabilité de caisse renvoie vers la comptabilité générale', function () {
    $this->actingAs(comptable())
        ->get(route('accounting.index'))
        ->assertOk()
        ->assertSee(route('accounting.ledger.index'));
});

// ── Plan de comptes & comptes tiers ──────────────────────────────────────────

test('le plan de comptes retire la section centres analytiques et affiche les onglets Plan général et Plan tiers', function () {
    $this->actingAs(comptable())
        ->get(route('accounting.ledger.accounts'))
        ->assertOk()
        ->assertDontSee('Plan de comptes et centres analytiques')
        ->assertDontSee('Code du centre')
        ->assertDontSee('Code du traitement TVA')
        ->assertSee('Créer un compte comptable')
        ->assertSee('Plan général')
        ->assertSee('Plan tiers');

    $this->actingAs(comptable())
        ->get(route('accounting.ledger.accounts', ['tab' => 'tiers']))
        ->assertOk()
        ->assertSee('Plan tiers')
        ->assertSee('411000')
        ->assertSee('401000');
});

test('la création de compte valide la longueur de 3 à 8 chiffres, classe le compte et gère les comptes tiers', function () {
    $user = comptable();

    // Moins de 3 caractères -> refusé
    $this->actingAs($user)
        ->from(route('accounting.ledger.accounts'))
        ->post(route('accounting.ledger.accounts.store'), [
            'account_type' => 'general',
            'code' => '62',
            'label' => 'Trop court',
            'is_postable' => '1',
        ])
        ->assertSessionHasErrors('code');

    // Plus de 8 caractères -> refusé
    $this->actingAs($user)
        ->from(route('accounting.ledger.accounts'))
        ->post(route('accounting.ledger.accounts.store'), [
            'account_type' => 'general',
            'code' => '628100001',
            'label' => 'Trop long',
            'is_postable' => '1',
        ])
        ->assertSessionHasErrors('code');

    // Création d'un compte général (3 à 8 caractères) -> classe 6, onglet général
    $this->actingAs($user)
        ->post(route('accounting.ledger.accounts.store'), [
            'account_type' => 'general',
            'code' => '6281',
            'label' => 'Frais de télécommunications hôtel',
            'is_postable' => '1',
        ])
        ->assertRedirect(route('accounting.ledger.accounts', ['tab' => 'general']));

    $general = Account::where('code', '6281')->firstOrFail();
    expect($general->account_class)->toBe(6)
        ->and($general->is_collective)->toBeFalse()
        ->and($general->isThirdParty())->toBeFalse();

    $this->actingAs($user)
        ->get(route('accounting.ledger.accounts', ['tab' => 'general']))
        ->assertOk()
        ->assertSee('6281')
        ->assertSee('Frais de télécommunications hôtel');

    // Création d'un compte tiers (jusqu'à 8 chiffres) -> classe 4, onglet Tiers
    $this->actingAs($user)
        ->post(route('accounting.ledger.accounts.store'), [
            'account_type' => 'tiers',
            'code' => '41100008',
            'label' => 'Client Société Télécom',
            'is_postable' => '1',
        ])
        ->assertRedirect(route('accounting.ledger.accounts', ['tab' => 'tiers']));

    $tiers = Account::where('code', '41100008')->firstOrFail();
    expect($tiers->account_class)->toBe(4)
        ->and($tiers->is_collective)->toBeTrue()
        ->and($tiers->isThirdParty())->toBeTrue();

    $this->actingAs($user)
        ->get(route('accounting.ledger.accounts', ['tab' => 'tiers']))
        ->assertOk()
        ->assertSee('41100008')
        ->assertSee('Client Société Télécom');
});
