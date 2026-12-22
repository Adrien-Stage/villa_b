<?php

use App\Models\AuditLog;
use App\Models\CashRegisterSession;
use App\Models\Role;
use App\Models\ShopCategory;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Navigation;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RoleCatalog::sync();
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Hôtel de test', 'is_active' => true]);
    activerModules(['shop']);
});

function createShopUser(string $roleSlug, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'role' => $roleSlug,
        'is_active' => true,
    ], $attributes));
    $user->roles()->sync(Role::where('slug', $roleSlug)->pluck('id'));

    return $user->fresh();
}

function createShopArticle(array $attributes = []): ShopProduct
{
    $category = ShopCategory::firstOrCreate(
        ['name' => 'Boutique Test'],
        ['sort_order' => 1, 'is_active' => true]
    );

    return ShopProduct::create(array_merge([
        'shop_category_id' => $category->id,
        'name' => 'Bracelet artisanal',
        'sku' => 'ART-000100',
        'price' => 500000, // 5 000 FCFA
        'stock_quantity' => 10,
        'reorder_level' => 2,
        'is_active' => true,
    ], $attributes));
}

function openShopCashRegister(User $user): CashRegisterSession
{
    return CashRegisterSession::create([
        'user_id' => $user->id,
        'module' => 'shop',
        'opening_amount' => 0,
        'opened_at' => now(),
    ]);
}

test('la tuile boutique affiche Vente et Historique sans Commandes selon les rôles', function () {
    $cashier = createShopUser('shop_cashier');
    $this->actingAs($cashier);

    $cashierTabs = collect(Navigation::getGroupTabs('shop'))->pluck('label', 'route');
    expect($cashierTabs->values()->all())->not->toContain('Commandes')
        ->and($cashierTabs->get('shop.orders.create'))->toBe('Vente')
        ->and($cashierTabs->get('shop.orders.index'))->toBe('Historique');

    $manager = createShopUser('manager');
    $this->actingAs($manager);

    $managerTabs = collect(Navigation::getGroupTabs('shop'))->pluck('label', 'route');
    expect($managerTabs->has('shop.orders.create'))->toBeFalse()
        ->and($managerTabs->get('shop.orders.index'))->toBe('Historique');

    $controller = createShopUser('controller');
    $this->actingAs($controller);

    $controllerTabs = collect(Navigation::getGroupTabs('shop'))->pluck('label', 'route');
    expect($controllerTabs->has('shop.orders.create'))->toBeFalse()
        ->and($controllerTabs->get('shop.orders.index'))->toBe('Historique');
});

test('l onglet Historique ne reste pas actif lorsque l utilisateur ouvre la Page vente', function () {
    $cashier = createShopUser('shop_cashier');
    openShopCashRegister($cashier);

    $this->actingAs($cashier)->get(route('shop.orders.create'))->assertOk();

    expect(Navigation::isRouteActive('shop.orders.create'))->toBeTrue()
        ->and(Navigation::isRouteActive('shop.orders.index'))->toBeFalse();
});

test('la Page vente affiche les zones du croquis et encaisse avec calcul de monnaie', function () {
    $cashier = createShopUser('shop_cashier');
    openShopCashRegister($cashier);
    $article = createShopArticle(['name' => 'Tote bag Wetchah', 'sku' => 'ART-000101', 'price' => 500000, 'stock_quantity' => 6]);

    $this->actingAs($cashier)->get(route('shop.orders.create'))
        ->assertOk()
        ->assertSee('Page vente')
        ->assertSee('Panier')
        ->assertSee('Tote bag Wetchah')
        ->assertSee('Encaisser');

    $response = $this->actingAs($cashier)->post(route('shop.orders.store'), [
        'payment_method' => 'cash',
        'encaisser' => 1,
        'amount_received_fcfa' => 15000,
        'items' => [
            ['product_id' => $article->id, 'quantity' => 2],
        ],
    ]);

    $order = ShopOrder::latest('id')->first();
    expect($order)->not->toBeNull();

    $response->assertRedirect(route('shop.orders.create'))
        ->assertSessionHas('last_order_id', $order->id)
        ->assertSessionHas('last_order_number', $order->order_number)
        ->assertSessionHas('last_change_cents', 500000);

    expect($order->payment_status)->toBe('paid')
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->total_amount)->toBe(1000000)
        ->and($article->fresh()->stock_quantity)->toBe(4)
        ->and(AuditLog::where('action', 'like', "%{$order->order_number}%")->exists())->toBeTrue();
});

test('encaisser en espèces refuse un montant perçu inférieur au total', function () {
    $cashier = createShopUser('shop_cashier');
    openShopCashRegister($cashier);
    $article = createShopArticle(['name' => 'Café moulu', 'sku' => 'ART-000102', 'price' => 400000, 'stock_quantity' => 5]);

    $this->actingAs($cashier)
        ->from(route('shop.orders.create'))
        ->post(route('shop.orders.store'), [
            'payment_method' => 'cash',
            'encaisser' => 1,
            'amount_received_fcfa' => 3000,
            'items' => [
                ['product_id' => $article->id, 'quantity' => 1],
            ],
        ])
        ->assertRedirect(route('shop.orders.create'))
        ->assertSessionHasErrors('amount_received_fcfa');

    expect(ShopOrder::count())->toBe(0)
        ->and($article->fresh()->stock_quantity)->toBe(5);
});

test('la vente refuse de manière atomique une quantité cumulée dépassant le stock', function () {
    $cashier = createShopUser('shop_cashier');
    openShopCashRegister($cashier);
    $article = createShopArticle(['name' => 'Huile essentielle', 'sku' => 'ART-000103', 'price' => 300000, 'stock_quantity' => 3]);

    $this->actingAs($cashier)
        ->from(route('shop.orders.create'))
        ->post(route('shop.orders.store'), [
            'payment_method' => 'cash',
            'encaisser' => 1,
            'amount_received_fcfa' => 15000,
            'items' => [
                ['product_id' => $article->id, 'quantity' => 2],
                ['product_id' => $article->id, 'quantity' => 2],
            ],
        ])
        ->assertRedirect(route('shop.orders.create'))
        ->assertSessionHasErrors('items');

    expect(ShopOrder::count())->toBe(0)
        ->and($article->fresh()->stock_quantity)->toBe(3);
});

test('l Historique des ventes intègre live-search, filtre par texte, statut, mode, vendeur et dates', function () {
    $manager = createShopUser('shop_manager', ['name' => 'Alice Boutique']);
    $cashier = createShopUser('shop_cashier', ['name' => 'Boris Caisse']);

    $p1 = createShopArticle(['name' => 'Savon Karité', 'sku' => 'ART-000201', 'price' => 250000]);
    $p2 = createShopArticle(['name' => 'Thé Citronnelle', 'sku' => 'ART-000202', 'price' => 350000]);

    $o1 = ShopOrder::create([
        'order_number' => 'SHOP-HIST-001',
        'customer_name' => 'Jean Dupont',
        'total_items' => 2,
        'subtotal' => 500000,
        'tax_amount' => 0,
        'total_amount' => 500000,
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'created_by' => $cashier->id,
    ]);
    $o1->items()->create(['shop_product_id' => $p1->id, 'quantity' => 2, 'unit_price' => 250000, 'item_total' => 500000]);

    $o2 = ShopOrder::create([
        'order_number' => 'SHOP-HIST-002',
        'customer_name' => 'Marie Kouam',
        'total_items' => 1,
        'subtotal' => 350000,
        'tax_amount' => 0,
        'total_amount' => 350000,
        'payment_status' => 'unpaid',
        'payment_method' => 'card',
        'created_by' => $manager->id,
    ]);
    $o2->items()->create(['shop_product_id' => $p2->id, 'quantity' => 1, 'unit_price' => 350000, 'item_total' => 350000]);
    ShopOrder::where('id', $o2->id)->update(['created_at' => now()->subDays(5)]);

    // Présence du composant <x-live-search> et affichage global
    $this->actingAs($manager)->get(route('shop.orders.index'))
        ->assertOk()
        ->assertSee('SHOP-HIST-001')
        ->assertSee('SHOP-HIST-002')
        ->assertSee('id="shop-orders-table-container"', false)
        ->assertSee('liveSearch(', false);

    // Recherche par nom d'article
    $this->actingAs($manager)->get(route('shop.orders.index', ['search' => 'Karité']))
        ->assertOk()
        ->assertSee('SHOP-HIST-001')
        ->assertDontSee('SHOP-HIST-002');

    // Recherche par SKU
    $this->actingAs($manager)->get(route('shop.orders.index', ['search' => 'ART-000202']))
        ->assertOk()
        ->assertSee('SHOP-HIST-002')
        ->assertDontSee('SHOP-HIST-001');

    // Filtre combiné statut + mode + vendeur + plage de dates
    $this->actingAs($manager)->get(route('shop.orders.index', [
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'created_by' => $cashier->id,
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->toDateString(),
    ]))
        ->assertOk()
        ->assertSee('SHOP-HIST-001')
        ->assertDontSee('SHOP-HIST-002')
        ->assertSee('5 000 FCFA');

    // Rejet propre si la date de début dépasse la date de fin
    $this->actingAs($manager)
        ->from(route('shop.orders.index'))
        ->get(route('shop.orders.index', [
            'date_from' => now()->toDateString(),
            'date_to' => now()->subDays(3)->toDateString(),
        ]))
        ->assertRedirect(route('shop.orders.index'))
        ->assertSessionHasErrors('date_to');
});

test('la sidebar boutique met Vente en tete, Articles avant Demandes et la tuile atterrit sur Vente', function () {
    $shopManager = createShopUser('shop_manager');
    $this->actingAs($shopManager);

    $tabs = collect(Navigation::getGroupTabs('shop'));
    expect($tabs->pluck('route')->all())->toBe([
        'shop.orders.create',
        'shop.orders.index',
        'shop.cash_register.index',
        'shop.products.index',
        'economat.requisitions.index',
    ]);

    $shopGroup = collect(Navigation::getLauncherGroups())->firstWhere('id', 'shop');
    expect($shopGroup['url'])->toBe(route('shop.orders.create'));

    $cashier = createShopUser('shop_cashier');
    $this->actingAs($cashier);
    $cashierGroup = collect(Navigation::getLauncherGroups())->firstWhere('id', 'shop');
    expect($cashierGroup['url'])->toBe(route('shop.orders.create'));

    $readOnlyManager = createShopUser('manager');
    $this->actingAs($readOnlyManager);
    $managerGroup = collect(Navigation::getLauncherGroups())->firstWhere('id', 'shop');
    expect($managerGroup['url'])->toBe(route('shop.orders.index'));
});

test('Historique masque les boutons de caisse et un comptage en attente bloque vente et alerte deconnexion', function () {
    $shopManager = createShopUser('shop_manager');

    // Sans caisse ouverte : ni Ouvrir la caisse, ni Fermer dans Historique
    $this->actingAs($shopManager)->get(route('shop.orders.index'))
        ->assertOk()
        ->assertDontSee('Ouvrir la caisse')
        ->assertDontSee(route('shop.cash_register.close'), false);

    // Ouverture de caisse -> atterrit sur la Page vente
    $this->actingAs($shopManager)
        ->post(route('shop.cash_register.open.store'), ['opening_amount' => 10000])
        ->assertRedirect(route('shop.orders.create'));

    // Même caisse ouverte, Historique n'affiche pas Fermer
    $this->actingAs($shopManager)->get(route('shop.orders.index'))
        ->assertOk()
        ->assertDontSee('Ouvrir la caisse')
        ->assertDontSee(route('shop.cash_register.close'), false);

    // Fermeture/comptage de caisse -> status = pending_review, closed_at = null
    $this->actingAs($shopManager)
        ->post(route('shop.cash_register.close.store'), [
            'actual_closing_amount' => 10000,
            'closing_notes' => 'Fin de service',
        ])
        ->assertRedirect(route('shop.orders.index'));

    $session = CashRegisterSession::where('user_id', $shopManager->id)->firstOrFail();
    expect($session->status)->toBe('pending_review')
        ->and($session->closed_at)->toBeNull();

    // Plus de bouton Fermer dans Historique, et accès à Vente refusé tant que non contresigné
    $this->actingAs($shopManager)->get(route('shop.orders.index'))
        ->assertOk()
        ->assertDontSee(route('shop.cash_register.close'), false)
        ->assertDontSee('Ouvrir la caisse');

    $this->actingAs($shopManager)->get(route('shop.orders.create'))
        ->assertRedirect(route('shop.orders.index'))
        ->assertSessionHas('warning');

    // La déconnexion ne propose plus "fermer la caisse" après le comptage
    $this->actingAs($shopManager)
        ->post(route('logout'))
        ->assertSessionMissing('confirm_logout_caisse_open');
});

test('la vente boutique accepte mtn_momo et orange_money, refuse mobile_money générique et numérote en BTQ-AAAA-NNNN', function () {
    $cashier = createShopUser('shop_cashier');
    openShopCashRegister($cashier);
    $article = createShopArticle(['name' => 'Étole', 'sku' => 'ART-000301', 'price' => 400000, 'stock_quantity' => 5]);
    $year = now()->year;

    $this->actingAs($cashier)
        ->from(route('shop.orders.create'))
        ->post(route('shop.orders.store'), [
            'payment_method' => 'mobile_money',
            'encaisser' => 1,
            'items' => [['product_id' => $article->id, 'quantity' => 1]],
        ])
        ->assertRedirect(route('shop.orders.create'))
        ->assertSessionHasErrors('payment_method');

    $this->actingAs($cashier)
        ->post(route('shop.orders.store'), [
            'payment_method' => 'mtn_momo',
            'encaisser' => 1,
            'items' => [['product_id' => $article->id, 'quantity' => 1]],
        ])
        ->assertRedirect();

    $this->actingAs($cashier)
        ->post(route('shop.orders.store'), [
            'payment_method' => 'orange_money',
            'encaisser' => 1,
            'items' => [['product_id' => $article->id, 'quantity' => 1]],
        ])
        ->assertRedirect();

    expect(ShopOrder::orderBy('id')->pluck('order_number')->all())
        ->toBe(["BTQ-{$year}-0001", "BTQ-{$year}-0002"]);
});
