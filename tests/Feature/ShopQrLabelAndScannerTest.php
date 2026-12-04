<?php

use App\Models\CashRegisterSession;
use App\Models\Role;
use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\ShopScannerScan;
use App\Models\ShopScannerSession;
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

function createQrShopUser(string $roleSlug): User
{
    $user = User::factory()->create(['role' => $roleSlug, 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', $roleSlug)->pluck('id'));

    return $user->fresh();
}

function createQrShopProduct(array $overrides = []): ShopProduct
{
    $category = ShopCategory::firstOrCreate(
        ['name' => 'Boutique QR'],
        ['sort_order' => 1, 'is_active' => true]
    );

    return ShopProduct::create(array_merge([
        'shop_category_id' => $category->id,
        'name' => 'Huile de Baobab',
        'sku' => 'ART-000501',
        'barcode' => '3270190020105',
        'price' => 450000,
        'stock_quantity' => 12,
        'reorder_level' => 2,
        'is_active' => true,
    ], $overrides));
}

test('creer un article redirige vers le choix QR code seul ou etiquette entiere', function () {
    $manager = createQrShopUser('shop_manager');
    $category = ShopCategory::create(['name' => 'Artisanat', 'sort_order' => 1, 'is_active' => true]);

    $response = $this->actingAs($manager)->post(route('shop.products.store'), [
        'shop_category_id' => $category->id,
        'name' => 'Savon Karité',
        'sku' => 'ART-000500',
        'barcode' => '6901234567892',
        'price' => 2500,
        'stock_quantity' => 10,
        'reorder_level' => 2,
        'is_active' => 1,
    ]);

    $product = ShopProduct::where('sku', 'ART-000500')->firstOrFail();
    expect($product->barcode)->toBe('6901234567892');

    $response->assertRedirect(route('shop.products.labels', $product));

    $this->actingAs($manager)->get(route('shop.products.labels', $product))
        ->assertOk()
        ->assertSee('Code QR seul')
        ->assertSee('Étiquette entière')
        ->assertSee('Télécharger PNG')
        ->assertSee('Télécharger SVG')
        ->assertSee('Savon Karité')
        ->assertSee('ART-000500');
});

test('telechargement QR code seul en SVG et PNG et generation PDF etiquette complete ou QR seul', function () {
    $manager = createQrShopUser('shop_manager');
    $product = createQrShopProduct();

    $svg = $this->actingAs($manager)
        ->get(route('shop.products.qr', ['product' => $product, 'format' => 'svg']));
    $svg->assertOk();
    expect($svg->headers->get('content-type'))->toContain('image/svg+xml')
        ->and($svg->getContent())->toContain('<svg');

    $png = $this->actingAs($manager)
        ->get(route('shop.products.qr', ['product' => $product, 'format' => 'png']));
    $png->assertOk();
    expect($png->headers->get('content-type'))->toContain('image/png')
        ->and(substr($png->getContent(), 0, 4))->toBe("\x89PNG");

    $pdfFull = $this->actingAs($manager)
        ->get(route('shop.products.labels.pdf', ['product' => $product, 'mode' => 'full', 'copies' => 6]));
    $pdfFull->assertOk();
    expect($pdfFull->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($pdfFull->getContent(), 0, 4))->toBe('%PDF');

    $pdfQrOnly = $this->actingAs($manager)
        ->get(route('shop.products.labels.pdf', ['product' => $product, 'mode' => 'qr_only', 'copies' => 8, 'show_code' => 0]));
    $pdfQrOnly->assertOk();
    expect($pdfQrOnly->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($pdfQrOnly->getContent(), 0, 4))->toBe('%PDF');
});

test('le pont telephone scanner resout QR Wetchah (SKU) et code-barres fabricant (EAN-13) vers la Page vente', function () {
    $cashier = createQrShopUser('shop_cashier');
    CashRegisterSession::create([
        'user_id' => $cashier->id,
        'module' => 'shop',
        'status' => 'open',
        'opening_amount' => 0,
        'opened_at' => now(),
    ]);

    $product = createQrShopProduct([
        'sku' => 'ART-000601',
        'barcode' => '3270190020999',
        'stock_quantity' => 5,
    ]);
    $outOfStock = createQrShopProduct([
        'name' => 'Écharpe épuisée',
        'sku' => 'ART-000602',
        'barcode' => null,
        'stock_quantity' => 0,
    ]);

    $this->actingAs($cashier)->get(route('shop.orders.create'))
        ->assertOk()
        ->assertSee('Téléphone scanner')
        ->assertSee('input[name="_token"]', false);

    $sessionRes = $this->actingAs($cashier)
        ->withHeaders(['X-CSRF-TOKEN' => csrf_token()])
        ->postJson(route('shop.scanner.session.store'))
        ->assertOk()
        ->assertJsonStructure(['id', 'token', 'scan_url', 'qr_svg_data_uri']);

    $token = $sessionRes->json('token');

    // Ouverture de la page scanner mobile : marque la session appairée
    $this->actingAs($cashier)
        ->get(route('shop.scanner.show', $token))
        ->assertOk()
        ->assertSee('Scanner vers Page vente');

    $session = ShopScannerSession::where('token', $token)->firstOrFail();
    expect($session->paired_at)->not->toBeNull();

    // Scan 1 par QR code Wetchah (SKU)
    $this->actingAs($cashier)
        ->postJson(route('shop.scanner.scan', $token), ['code' => 'ART-000601'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('product.id', $product->id);

    // Scan 2 par code-barres fabricant (EAN-13)
    $this->actingAs($cashier)
        ->postJson(route('shop.scanner.scan', $token), ['code' => '3270190020999'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('product.id', $product->id);

    // Code inconnu -> 404 JSON
    $this->actingAs($cashier)
        ->postJson(route('shop.scanner.scan', $token), ['code' => 'INCONNU-999'])
        ->assertNotFound()
        ->assertJsonPath('ok', false);

    // Produit en rupture -> 422 JSON
    $this->actingAs($cashier)
        ->postJson(route('shop.scanner.scan', $token), ['code' => $outOfStock->sku])
        ->assertUnprocessable()
        ->assertJsonPath('ok', false);

    // Polling depuis Page vente : reçoit les 2 scans et les marque consommés
    $poll1 = $this->actingAs($cashier)
        ->getJson(route('shop.scanner.session.poll', ['token' => $token, 'after_id' => 0]))
        ->assertOk()
        ->assertJsonPath('paired', true);

    expect($poll1->json('scans'))->toHaveCount(2)
        ->and(ShopScannerScan::whereNull('consumed_at')->count())->toBe(0);

    // Un second poll ne renvoie plus les scans déjà consommés
    $lastId = $poll1->json('scans.1.id');
    $this->actingAs($cashier)
        ->getJson(route('shop.scanner.session.poll', ['token' => $token, 'after_id' => $lastId]))
        ->assertOk()
        ->assertJsonCount(0, 'scans');
});

test('seuls les roles autorises a vendre peuvent utiliser le scanner mobile', function () {
    $cashier = createQrShopUser('shop_cashier');
    $manager = createQrShopUser('manager');
    $controller = createQrShopUser('controller');
    $product = createQrShopProduct();

    $token = $this->actingAs($cashier)
        ->postJson(route('shop.scanner.session.store'))
        ->assertOk()
        ->json('token');

    $this->actingAs($manager)->get(route('shop.scanner.show', $token))->assertRedirect();
    $this->actingAs($manager)->getJson(route('shop.scanner.show', $token))->assertForbidden();
    $this->actingAs($controller)->postJson(route('shop.scanner.scan', $token), ['code' => $product->sku])->assertForbidden();

    // Le manager/contrôleur peuvent consulter l'écran étiquette & QR en lecture
    $this->actingAs($manager)->get(route('shop.products.labels', $product))->assertOk();
    $this->actingAs($controller)->get(route('shop.products.labels', $product))->assertOk();
});
