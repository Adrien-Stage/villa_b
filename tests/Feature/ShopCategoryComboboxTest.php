<?php

use App\Models\Role;
use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RoleCatalog::sync();
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Hôtel de test', 'is_active' => true]);
    activerModules(['shop']);
});

function createCategoryShopManager(): User
{
    $user = User::factory()->create(['role' => 'shop_manager', 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', 'shop_manager')->pluck('id'));

    return $user->fresh();
}

test('les écrans de création et édition affichent le combobox catégorie filtrable et créateur', function () {
    $manager = createCategoryShopManager();
    $cat = ShopCategory::create(['name' => 'Souvenirs', 'sort_order' => 1, 'is_active' => true]);
    $product = ShopProduct::create([
        'shop_category_id' => $cat->id,
        'name' => 'Masque sculpté',
        'sku' => 'ART-000901',
        'price' => 1500000,
        'stock_quantity' => 3,
        'reorder_level' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($manager)->get(route('shop.products.create'))
        ->assertOk()
        ->assertSee('shopCategoryPicker', false)
        ->assertSee('role="combobox"', false)
        ->assertSee('Souvenirs');

    $this->actingAs($manager)->get(route('shop.products.edit', $product))
        ->assertOk()
        ->assertSee('shopCategoryPicker', false)
        ->assertSee('role="combobox"', false)
        ->assertSee('Souvenirs');
});

test('saisir une nouvelle catégorie lors de la création d un article la crée automatiquement', function () {
    $manager = createCategoryShopManager();

    $response = $this->actingAs($manager)->post(route('shop.products.store'), [
        'shop_category_id' => '',
        'category_name' => '  Vannerie artisanale  ',
        'name' => 'Panier tressé',
        'sku' => 'ART-000910',
        'price' => 8500,
        'stock_quantity' => 6,
        'reorder_level' => 2,
        'is_active' => 1,
    ]);

    $createdCategory = ShopCategory::where('name', 'Vannerie artisanale')->first();
    expect($createdCategory)->not->toBeNull()
        ->and($createdCategory->is_active)->toBeTrue();

    $product = ShopProduct::where('sku', 'ART-000910')->firstOrFail();
    expect($product->shop_category_id)->toBe($createdCategory->id);

    $response->assertRedirect(route('shop.products.labels', $product));
});

test('saisir le nom d une catégorie existante sans tenir compte de la casse la réutilise sans doublon', function () {
    $manager = createCategoryShopManager();
    $existing = ShopCategory::create(['name' => 'Cosmétiques', 'sort_order' => 1, 'is_active' => true]);

    $this->actingAs($manager)->post(route('shop.products.store'), [
        'shop_category_id' => '',
        'category_name' => '  cosmétiques ',
        'name' => 'Lait corporel',
        'sku' => 'ART-000911',
        'price' => 4000,
        'stock_quantity' => 5,
        'reorder_level' => 1,
        'is_active' => 1,
    ])->assertRedirect();

    expect(ShopCategory::count())->toBe(1)
        ->and(ShopProduct::where('sku', 'ART-000911')->value('shop_category_id'))->toBe($existing->id);
});

test('l édition d un article peut aussi créer une nouvelle catégorie automatiquement', function () {
    $manager = createCategoryShopManager();
    $oldCat = ShopCategory::create(['name' => 'Textile', 'sort_order' => 1, 'is_active' => true]);
    $product = ShopProduct::create([
        'shop_category_id' => $oldCat->id,
        'name' => 'Sac en cuir',
        'sku' => 'ART-000912',
        'price' => 2500000,
        'stock_quantity' => 4,
        'reorder_level' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($manager)->patch(route('shop.products.update', $product), [
        'shop_category_id' => '',
        'category_name' => 'Maroquinerie',
        'name' => 'Sac en cuir',
        'sku' => 'ART-000912',
        'price' => 25000,
        'stock_quantity' => 4,
        'reorder_level' => 1,
        'is_active' => 1,
    ])->assertRedirect(route('shop.products.index'));

    $newCat = ShopCategory::where('name', 'Maroquinerie')->first();
    expect($newCat)->not->toBeNull()
        ->and($product->fresh()->shop_category_id)->toBe($newCat->id);
});

test('une soumission sans catégorie existante ni nom saisi est refusée en français', function () {
    $manager = createCategoryShopManager();

    $this->actingAs($manager)
        ->from(route('shop.products.create'))
        ->post(route('shop.products.store'), [
            'shop_category_id' => '',
            'category_name' => '   ',
            'name' => 'Article orphelin',
            'sku' => 'ART-000913',
            'price' => 1000,
            'stock_quantity' => 2,
            'reorder_level' => 1,
        ])
        ->assertRedirect(route('shop.products.create'))
        ->assertSessionHasErrors('shop_category_id');

    expect(ShopCategory::count())->toBe(0)
        ->and(ShopProduct::count())->toBe(0);
});
