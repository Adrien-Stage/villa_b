<?php

use App\Models\Role;
use App\Models\StockItem;
use App\Models\StockRequisition;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PermissionResolver;
use App\Support\DutySegregation;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use App\Support\PointOfSaleCatalog;
use App\Support\RoleCatalog;
use App\Support\SettingsTabs;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Le responsable financier dirige la comptabilité et les finances : il fixe
 * les tarifs et les prix de tous les services, en plus de ceux qui les
 * fixaient déjà, et consulte les chiffres de tous les services. Il encadre
 * les comptables (dont il détient les droits), le contrôle de gestion et
 * l'économat — sans faire le travail du magasin ni prendre le rôle du
 * contrôleur.
 */

beforeEach(function () {
    $this->seed([\Database\Seeders\TenantSeeder::class, \Database\Seeders\RoomTypeSeeder::class, \Database\Seeders\RoomSeeder::class]);
    RoleCatalog::sync();
    activerModules(['hebergement', 'reservations', 'clients', 'restaurant', 'shop', 'housekeeping', 'accounting', 'comptabilite', 'analytics']);
});

function financier(): User
{
    $user = User::factory()->create(['name' => 'Ruth Ngo', 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', 'finance_manager')->pluck('id'));

    return $user->fresh();
}

test("le rôle s'appelle Responsable financier et ne porte à lui seul aucun cumul interdit", function () {
    expect(Role::where('slug', 'finance_manager')->value('name'))->toBe('Responsable financier')
        ->and(RoleCatalog::developper(['finance_manager']))->toContain('accountant')
        ->not->toContain('econome')->not->toContain('storekeeper')->not->toContain('controller')
        ->and(DutySegregation::conflictsFor(['finance_manager']))->toBe([]);
});

test('il consulte tout ce que consulte le contrôle de gestion', function () {
    $manquants = [];
    foreach (PermissionCatalog::all() as $droit => $roles) {
        if (in_array('controller', $roles, true) && PermissionCatalog::estLecture($droit) && ! in_array('finance_manager', $roles, true)) {
            $manquants[] = $droit;
        }
    }

    expect($manquants)->toBe([]);
});

test('le responsable financier peut comparer les tarifs fournisseurs dans les deux parcours d’achat', function () {
    $article = StockItem::create(['name' => 'Farine', 'unit' => 'kg']);
    $fournisseur = Supplier::create(['name' => 'Meunerie du Centre']);
    $article->suppliers()->attach($fournisseur->id, ['purchase_price' => 250_000]);

    $this->actingAs(financier());

    foreach (['economat.orders.fournisseurs', 'economat.purchase_requests.fournisseurs'] as $route) {
        $this->getJson(route($route, $article))->assertOk()
            ->assertJsonPath('article.id', $article->id)
            ->assertJsonPath('fournisseurs.0.id', $fournisseur->id)
            ->assertJsonPath('fournisseurs.0.tarif', 250_000);
    }
});

test("il fixe les prix de tous les services et valide les achats, sans tenir le magasin", function () {
    $droits = app(PermissionResolver::class);
    $user = financier();

    foreach ([
        'rooms.rates.creer', 'rooms.rates.modifier', 'rooms.rates.types.modifier',
        'settings.packages.modifier', 'settings.partners.modifier', 'settings.services.modifier', 'settings.modifier',
        'restaurant.menus.items.modifier', 'shop.products.modifier', 'housekeeping.minibar.articles.modifier',
        'economat.purchase_requests.approve', 'economat.purchase_requests.reject', 'economat.requisitions.endorse',
        'accounting.voir', 'planning.affectations.creer',
    ] as $droit) {
        expect($droits->allows($user, $droit))->toBeTrue("{$droit} devrait être permis");
    }

    foreach ([
        'economat.orders.creer', 'economat.receipts.creer', 'economat.items.adjust', 'economat.requisitions.deliver',
        'restaurant.menus.items.creer', 'shop.products.creer', 'rooms.types.supprimer', 'users.creer',
    ] as $droit) {
        expect($droits->allows($user, $droit))->toBeFalse("{$droit} ne devrait pas être permis");
    }
});

test('ses tuiles mènent à ses écrans, et chaque tuile s\'ouvre', function () {
    $user = financier();
    $tuiles = collect(Navigation::getLauncherGroups($user))->mapWithKeys(fn ($g) => [$g['id'] => parse_url($g['url'], PHP_URL_PATH)])->all();

    expect($tuiles)->toHaveKeys(['hotel', 'restaurant', 'economat', 'accounting', 'clients', 'users', 'shop', 'settings', 'planning'])
        ->and($tuiles)->not->toHaveKey('gestion')
        ->and($tuiles['hotel'])->toBe('/hebergement/tarifs')
        ->and($tuiles['restaurant'])->toBe(parse_url(route('restaurant.billing.index'), PHP_URL_PATH));

    $this->actingAs($user);
    foreach ($tuiles as $id => $chemin) {
        $statut = $this->get($chemin)->status();
        expect($statut)->toBe(200, "la tuile {$id} ({$chemin}) répond {$statut}");
    }

    $this->get(route('rooms.rates.index'))->assertOk()->assertSee('Tarifs');
});

test('Paramètres lui ouvre les onglets des prix', function () {
    $user = financier();

    expect(SettingsTabs::parDefaut($user))->toBe('hebergement');
    foreach (['hebergement', 'taxes', 'services', 'partners'] as $onglet) {
        expect(SettingsTabs::peutRegler($user, $onglet))->toBeTrue($onglet);
    }
    foreach (['general', 'housekeeping', 'restaurant', 'shop', 'inventaire', 'quarts', 'economat'] as $onglet) {
        expect(SettingsTabs::peutRegler($user, $onglet))->toBeFalse($onglet);
    }

    $this->actingAs($user)->get(route('settings.index'))->assertOk()
        ->assertSee('Tarification & Réductions', false)
        ->assertSee('Taxes & Tarifs', false);

    $this->post(route('settings.update', ['tab' => 'reception']), ['settings' => ['capacity_surcharge_percentage' => 15]])->assertRedirect();
    expect(\App\Models\Tenant::first()->settings['reception']['capacity_surcharge_percentage'])->toBe(15);
});

test('il voit tous les restaurants et reçoit les alertes de stock', function () {
    $user = financier();

    expect(app(\App\Services\RestaurantContext::class)->vueGlobale($user))->toBeTrue();

    \Illuminate\Support\Facades\Notification::fake();
    $article = \App\Models\StockItem::create(['name' => 'Riz', 'unit' => 'kg', 'current_stock' => 0, 'min_stock' => 5, 'is_active' => true]);
    app(\App\Services\StockService::class)->recordOpening($article, 10, 100000);
    app(\App\Services\StockService::class)->recordOut($article->fresh(), 6);

    \Illuminate\Support\Facades\Notification::assertSentTo($user, \App\Notifications\StockItemBelowThreshold::class);
});

test('il consulte les bons de tous les services, mais ne vise et ne valide que ceux de sa comptabilité', function () {
    PointOfSaleCatalog::sync();
    activerModules(['economat', 'restaurant', 'comptabilite']);

    $raf = financier();

    $chefCuisinier = User::factory()->create(['name' => 'Chef Paul', 'is_active' => true]);
    $chefCuisinier->roles()->sync(Role::where('slug', 'restaurant_chief')->pluck('id'));

    $comptable = User::factory()->create(['name' => 'Jean Compta', 'is_active' => true]);
    $comptable->roles()->sync(Role::where('slug', 'accountant')->pluck('id'));

    $huile = StockItem::create([
        'name'          => 'Huile végétale 5L',
        'unit'          => 'bidon',
        'current_stock' => 20,
        'average_cost'  => 450000,
        'is_active'     => true,
    ]);
    $papier = StockItem::create([
        'name'          => 'Ramettes A4',
        'unit'          => 'ramette',
        'current_stock' => 30,
        'average_cost'  => 350000,
        'is_active'     => true,
    ]);

    // Le chef cuisinier demande pour la restauration : sa demande part
    // directement à l'économat, sans visa.
    $this->actingAs($chefCuisinier)->post(route('economat.requisitions.store'), [
        'department' => 'restaurant',
        'purpose'    => 'Service du soir cuisine',
        'lines'      => [['stock_item_id' => $huile->id, 'quantity' => 2]],
    ])->assertSessionHasNoErrors();
    $bonCuisine = StockRequisition::latest('id')->first();
    expect($bonCuisine->status)->toBe(StockRequisition::STATUS_PENDING);

    // Le comptable demande pour la comptabilité : son RAF doit viser.
    $this->actingAs($comptable)->post(route('economat.requisitions.store'), [
        'department' => 'comptabilite',
        'purpose'    => 'Fournitures de bureau',
        'lines'      => [['stock_item_id' => $papier->id, 'quantity' => 3]],
    ])->assertSessionHasNoErrors();
    $bonCompta = StockRequisition::latest('id')->first();
    expect($bonCompta->status)->toBe(StockRequisition::STATUS_AWAITING_ENDORSEMENT);

    // Vue globale : il voit les deux services, y compris la cuisine.
    $this->actingAs($raf)->get(route('economat.requisitions.index'))
        ->assertOk()
        ->assertSee('Bons de réquisition &amp; Demandes des services', false)
        ->assertSee($bonCuisine->number)
        ->assertSee($bonCompta->number)
        ->assertSee('Restauration / Cuisine &amp; Bar', false)
        ->assertSee('Chef Paul')
        ->assertSee('À viser');

    // Sur un bon d'un autre service : consultation seule, aucune action.
    $this->get(route('economat.requisitions.show', $bonCuisine))
        ->assertOk()
        ->assertSee($bonCuisine->number)
        ->assertSee('Huile végétale 5L')
        ->assertDontSee('Viser la demande')
        ->assertDontSee('Valider la demande')
        ->assertDontSee('Confirmer la livraison et déstocker')
        ->assertDontSee('Annuler ce bon de réquisition');

    $this->post(route('economat.requisitions.endorse', $bonCuisine), ['decision' => 'viser'])->assertForbidden();
    $this->post(route('economat.requisitions.approve', $bonCuisine))->assertSessionHas('access_denied_popup', true);
    $this->post(route('economat.requisitions.deliver', $bonCuisine))->assertSessionHas('access_denied_popup', true);
    $this->post(route('economat.requisitions.cancel', $bonCuisine))->assertSessionHas('access_denied_popup', true);

    // Sur un bon de son service, il vise ; la validation reste à l'économat.
    $this->get(route('economat.requisitions.show', $bonCompta))
        ->assertOk()
        ->assertSee('Viser la demande')
        ->assertDontSee('Valider la demande')
        ->assertDontSee('Confirmer la livraison et déstocker');
    $this->post(route('economat.requisitions.endorse', $bonCompta), ['decision' => 'viser'])
        ->assertSessionHas('success');

    expect($bonCompta->fresh()->status)->toBe(StockRequisition::STATUS_PENDING)
        ->and($bonCompta->fresh()->endorsed_by)->toBe($raf->id);
});
