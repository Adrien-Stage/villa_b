<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GroupBooking;
use App\Models\Guest;
use App\Models\PartnerOrganization;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\ReceptionSale;
use App\Models\ReceptionSaleItem;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBanquetPayment;
use App\Models\RestaurantCustomerOrder;
use App\Models\RestaurantCustomerOrderItem;
use App\Models\RestaurantMenuCategory;
use App\Models\RestaurantMenuItem;
use App\Models\RestaurantPantryCategory;
use App\Models\RestaurantPantryItem;
use App\Models\RestaurantRecipe;
use App\Models\RestaurantRecipeLine;
use App\Models\Room;
use App\Models\RoomCostItem;
use App\Models\RoomCostSheet;
use App\Models\RoomPackage;
use App\Models\RoomType;
use App\Models\ServiceItem;
use App\Models\ShopCategory;
use App\Models\ShopOrder;
use App\Models\ShopOrderItem;
use App\Models\ShopProduct;
use App\Models\Space;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Tenant;
use App\Models\User;
use App\Support\RoleCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RoleCatalog::sync();
    Tenant::updateOrCreate(
        ['slug' => 'wetchah-app'],
        ['name' => 'Hôtel Zingana Test', 'is_active' => true]
    );
    activerModules(['analytics']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function analyticsTenant(): Tenant
{
    return Tenant::firstOrFail();
}

function analyticsManager(): User
{
    return User::factory()->create(['role' => 'manager', 'is_active' => true]);
}

function createSellableRoom(string $typeName = 'Standard', int $price = 5000000): Room
{
    $type = RoomType::create([
        'code' => strtoupper(substr(md5(uniqid('', true)), 0, 6)),
        'name' => $typeName,
        'base_capacity' => 2,
        'max_capacity' => 2,
        'base_price' => $price,
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);

    return Room::create([
        'room_type_id' => $type->id,
        'number' => (string) random_int(100, 9999),
        'status' => RoomStatus::AVAILABLE,
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);
}

test('les 4 sous-pages analytiques et exports respectent les droits d acces', function () {
    $manager = analyticsManager();
    $reception = User::factory()->create(['role' => 'reception', 'is_active' => true]);

    $this->actingAs($reception)
        ->getJson(route('analytics.occupancy'))
        ->assertForbidden();

    $this->actingAs($reception)
        ->getJson(route('analytics.export', ['dataset' => 'overview']))
        ->assertForbidden();

    foreach (['analytics.index', 'analytics.occupancy', 'analytics.clients', 'analytics.rankings'] as $routeName) {
        $this->actingAs($manager)
            ->get(route($routeName))
            ->assertOk()
            ->assertSee('aria-label="Rubriques de la tuile Analytique"', false)
            ->assertSee('Hébergement & Occupation')
            ->assertSee('Clientèle & Provenance')
            ->assertSee('Palmarès & Rentabilité');
    }
});

test('la vue d ensemble supporte la plage personnalisee, les banquets et calcule TO/RevPAR/deltas', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-15 12:00:00'));

    $manager = analyticsManager();
    $room = createSellableRoom('Deluxe', 4000000); // 40 000 FCFA
    $client = Customer::factory()->create(['country' => 'CM', 'nationality' => 'CM']);

    // Séjour de 2 nuits (10 -> 12 oct) sur plage 10..11 oct (2 jours * 1 chambre = 2 nuits dispo => TO = 100%)
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-2026-1001',
        'status' => BookingStatus::CHECKED_OUT,
        'check_in' => '2026-10-10',
        'check_out' => '2026-10-12',
        'total_nights' => 2,
        'price_per_night' => 4000000,
        'total_room_amount' => 8000000,
        'total_amount' => 8000000,
        'paid_amount' => 8000000,
        'adults_count' => 1,
    ]);

    // Période courante (10-11 oct) : 80 000 FCFA hébergement + 20 000 FCFA banquet
    Payment::create([
        'amount' => 8000000,
        'currency' => 'XAF',
        'method' => 'cash',
        'status' => 'completed',
        'reference' => 'PAY-CUR-1',
        'paid_at' => Carbon::parse('2026-10-10 14:00:00'),
    ]);

    // Période précédente équivalente (8-9 oct) : 40 000 FCFA
    Payment::create([
        'amount' => 4000000,
        'currency' => 'XAF',
        'method' => 'cash',
        'status' => 'completed',
        'reference' => 'PAY-PREV-1',
        'paid_at' => Carbon::parse('2026-10-08 14:00:00'),
    ]);

    $pos = PointOfSale::create([
        'code' => 'R1',
        'slug' => 'resto-1',
        'name' => 'Restaurant Central',
        'kind' => PointOfSale::KIND_RESTAURATION,
        'service_modes' => ['carte'],
        'services' => ['salle', 'banquet'],
        'is_active' => true,
    ]);
    $space = Space::create([
        'point_of_sale_id' => $pos->id,
        'name' => 'Salle Bamileke',
        'slug' => 'salle-bamileke',
        'type' => 'salle_banquet',
        'capacity' => 120,
        'is_active' => true,
    ]);
    $banquet = RestaurantBanquet::create([
        'point_of_sale_id' => $pos->id,
        'reference' => 'BQ-2026-01',
        'title' => 'Séminaire Regional',
        'client_name' => 'ONG Horizon',
        'event_date' => '2026-10-11',
        'space_id' => $space->id,
        'covers' => 50,
        'price_per_cover' => 1000000,
        'total_amount' => 50000000,
        'status' => 'confirmed',
        'created_by' => $manager->id,
    ]);
    RestaurantBanquetPayment::create([
        'restaurant_banquet_id' => $banquet->id,
        'reference' => 'BQP-1',
        'kind' => 'deposit',
        'amount' => 2000000,
        'payment_method' => 'cash',
        'paid_by' => $manager->id,
        'paid_at' => Carbon::parse('2026-10-11 10:00:00'),
    ]);

    $response = $this->actingAs($manager)->get(route('analytics.index', [
        'period' => 'custom',
        'from' => '2026-10-10',
        'to' => '2026-10-11',
    ]));

    $response->assertOk()
        ->assertSee('80 000')
        ->assertSee('100 000') // total = 80 000 + 20 000
        ->assertSee('100,0%')
        ->assertSee('aria-label="Légende : RevPAR &amp; ADR"', false);

    expect($response->viewData('hotelRevenue'))->toBe(8000000)
        ->and($response->viewData('banquetRevenue'))->toBe(2000000)
        ->and($response->viewData('totalRevenue'))->toBe(10000000)
        ->and($response->viewData('occupancySummary')['rate'])->toBe(100.0)
        ->and($response->viewData('occupancySummary')['revpar'])->toBe(4000000)
        ->and($response->viewData('deltas')['total'])->toBe(150.0);
});

test('l analyse d occupation calcule TO, ADR, RevPAR, gratuites, annulations, jours de semaine et J+30/J+90', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-05 10:00:00'));

    $manager = analyticsManager();
    $room1 = createSellableRoom('Suite Junior', 6000000);
    $room2 = Room::create([
        'room_type_id' => $room1->room_type_id,
        'number' => '202',
        'status' => RoomStatus::AVAILABLE,
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);
    $client = Customer::factory()->create();

    // Plage test : Lundi 2026-10-05 -> Mercredi 2026-10-07 (3 jours * 2 chambres = 6 nuitées dispo)
    // Séjour payant à cheval du 4 au 7 oct => 2 nuits (lun 5 + mar 6) sur la plage
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room1->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-OCC-1',
        'status' => BookingStatus::CHECKED_IN,
        'check_in' => '2026-10-04',
        'check_out' => '2026-10-07',
        'total_nights' => 3,
        'price_per_night' => 6000000,
        'total_room_amount' => 18000000,
        'total_amount' => 18000000,
        'adults_count' => 1,
    ]);

    // Séjour gratuit (1 nuit : 5 -> 6 oct)
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room2->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-OCC-2',
        'status' => BookingStatus::CONFIRMED,
        'is_complimentary' => true,
        'complimentary_reason' => 'Partenaire presse',
        'complimentary_value' => 6000000,
        'check_in' => '2026-10-05',
        'check_out' => '2026-10-06',
        'total_nights' => 1,
        'price_per_night' => 0,
        'total_room_amount' => 0,
        'total_amount' => 0,
        'adults_count' => 1,
    ]);

    // Réservation annulée
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room2->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-OCC-CANCEL',
        'status' => BookingStatus::CANCELLED,
        'check_in' => '2026-10-06',
        'check_out' => '2026-10-08',
        'total_nights' => 2,
        'price_per_night' => 6000000,
        'total_room_amount' => 12000000,
        'total_amount' => 12000000,
        'adults_count' => 1,
    ]);

    // Réservation future confirmée dans les 30 prochains jours (10 -> 13 oct : 3 nuits)
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room1->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-OCC-FUTUR',
        'status' => BookingStatus::CONFIRMED,
        'check_in' => '2026-10-10',
        'check_out' => '2026-10-13',
        'total_nights' => 3,
        'price_per_night' => 6000000,
        'total_room_amount' => 18000000,
        'total_amount' => 18000000,
        'adults_count' => 1,
    ]);

    Payment::create([
        'amount' => 12000000,
        'currency' => 'XAF',
        'method' => 'card',
        'status' => 'completed',
        'reference' => 'PAY-OCC-1',
        'paid_at' => Carbon::parse('2026-10-05 15:00:00'),
    ]);

    $response = $this->actingAs($manager)->get(route('analytics.occupancy', [
        'period' => 'custom',
        'from' => '2026-10-05',
        'to' => '2026-10-07',
    ]));

    $response->assertOk()
        ->assertSee('Suite Junior')
        ->assertSee('Lundi');

    $occ = $response->viewData('occupancy');
    // 2 nuits (VB-OCC-1) + 1 nuit (VB-OCC-2) = 3 nuits vendues sur 6 dispos => 50%
    expect($occ['summary']['sold_nights'])->toBe(3)
        ->and($occ['summary']['available_nights'])->toBe(6)
        ->and($occ['summary']['rate'])->toBe(50.0)
        ->and($occ['summary']['adr'])->toBe(4000000)
        ->and($occ['summary']['revpar'])->toBe(2000000)
        ->and($occ['complimentary']['count'])->toBe(1)
        ->and($occ['complimentary']['shortfall'])->toBe(6000000)
        ->and($occ['cancellations']['cancelled_count'])->toBe(1)
        ->and($occ['byWeekday'])->toHaveCount(7)
        // Lundi 5 oct a eu 2 chambres occupées sur 2 dispos = 100%
        ->and($occ['byWeekday'][0]['sold_nights'])->toBe(2)
        ->and($occ['byWeekday'][0]['occupancy_rate'])->toBe(100.0)
        // Prévision J+30 : 2 nuits restantes de VB-OCC-1 (5 et 6) + 1 nuit VB-OCC-2 (5) + 3 nuits VB-OCC-FUTUR = 6 nuits
        ->and($occ['forecast']['next_30']['confirmed_nights'])->toBe(6);
});

test('l analyse clientele distingue nouveaux vs recurrents, segments et pays/nationalites', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00'));

    $manager = analyticsManager();
    $room = createSellableRoom('Classique', 3000000);

    $partner = PartnerOrganization::create([
        'name' => 'Société Brasseries CM',
        'code' => 'SABC',
        'type' => 'company',
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);

    // Client 1 : récurrent (séjour passé + séjour courant), rattaché entreprise, pays FR
    $c1 = Customer::factory()->create([
        'first_name' => 'Claire',
        'last_name' => 'Dupont',
        'country' => 'FR',
        'nationality' => 'FR',
        'partner_organization_id' => $partner->id,
    ]);
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $c1->id,
        'booking_number' => 'VB-CLI-OLD',
        'status' => BookingStatus::COMPLETED,
        'check_in' => '2026-08-01',
        'check_out' => '2026-08-03',
        'total_nights' => 2,
        'price_per_night' => 3000000,
        'total_room_amount' => 6000000,
        'total_amount' => 6000000,
        'paid_amount' => 6000000,
        'adults_count' => 1,
    ]);
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $c1->id,
        'partner_organization_id' => $partner->id,
        'booking_number' => 'VB-CLI-CUR1',
        'status' => BookingStatus::CHECKED_OUT,
        'check_in' => '2026-10-10',
        'check_out' => '2026-10-12',
        'total_nights' => 2,
        'price_per_night' => 3000000,
        'total_room_amount' => 6000000,
        'total_amount' => 6000000,
        'paid_amount' => 6000000,
        'adults_count' => 1,
    ]);

    // Client 2 : nouveau client, pays vide mais fiche Guest check-in renseignée en CM
    $c2 = Customer::factory()->create([
        'first_name' => 'Paul',
        'last_name' => 'Fotso',
        'country' => null,
        'nationality' => null,
    ]);
    $group = GroupBooking::create([
        'booker_id' => $manager->id,
        'group_code' => 'GRP-2026-01',
        'contact_customer_id' => $c2->id,
        'group_name' => 'Congrès Medical',
        'event_type' => 'corporate',
        'start_date' => '2026-10-14',
        'end_date' => '2026-10-16',
        'status' => 'confirmed',
        'tenant_id' => analyticsTenant()->id,
    ]);
    $b2 = Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $c2->id,
        'group_booking_id' => $group->id,
        'booking_number' => 'VB-CLI-CUR2',
        'status' => BookingStatus::CHECKED_IN,
        'check_in' => '2026-10-14',
        'check_out' => '2026-10-16',
        'total_nights' => 2,
        'price_per_night' => 4500000,
        'total_room_amount' => 9000000,
        'total_amount' => 9000000,
        'paid_amount' => 9000000,
        'adults_count' => 1,
    ]);
    Guest::create([
        'booking_id' => $b2->id,
        'customer_id' => $c2->id,
        'first_name' => 'Paul',
        'last_name' => 'Fotso',
        'nationality' => 'CM',
    ]);

    $response = $this->actingAs($manager)->get(route('analytics.clients', [
        'period' => 'month',
    ]));

    $response->assertOk()
        ->assertSee('Claire Dupont')
        ->assertSee('Paul Fotso')
        ->assertSee('Société Brasseries CM')
        ->assertSee('France')
        ->assertSee('Cameroun');

    $data = $response->viewData('clientsData');
    expect($data['kpis']['active_customers'])->toBe(2)
        ->and($data['kpis']['recurring_customers'])->toBe(1)
        ->and($data['kpis']['new_customers'])->toBe(1)
        ->and($data['kpis']['retention_rate'])->toBe(50.0)
        ->and($data['topPartners'][0]['name'])->toBe('Société Brasseries CM')
        ->and(collect($data['topCountries'])->pluck('code')->all())->toContain('FR', 'CM');
});

test('le palmares et rentabilite classe restaurant, boutique, formules et services sans bloquer sans cout', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00'));

    $manager = analyticsManager();
    $room = createSellableRoom('Suite Royale', 8000000);
    $client = Customer::factory()->create();

    // Fiche technique chambre configurée
    RoomCostSheet::create([
        'room_type_id' => $room->room_type_id,
        'reference_occupants' => 1,
        'avg_length_of_stay' => 2,
        'fixed_cost_per_night' => 1000000,
        'tenant_id' => analyticsTenant()->id,
    ]);
    RoomCostItem::create([
        'room_type_id' => $room->room_type_id,
        'category' => 'utilities',
        'label' => 'Énergie',
        'unit_cost' => 500000,
        'quantity' => 1,
        'basis' => 'per_night',
        'tenant_id' => analyticsTenant()->id,
    ]);

    $package = RoomPackage::create([
        'name' => 'Demi-pension',
        'code' => 'HB',
        'pricing_mode' => 'fixed_per_night',
        'price' => 1500000,
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);

    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $client->id,
        'room_package_id' => $package->id,
        'booking_number' => 'VB-RANK-1',
        'status' => BookingStatus::CHECKED_OUT,
        'check_in' => '2026-10-10',
        'check_out' => '2026-10-12',
        'total_nights' => 2,
        'price_per_night' => 8000000,
        'total_room_amount' => 16000000,
        'package_amount' => 3000000,
        'total_amount' => 19000000,
        'adults_count' => 1,
    ]);

    // Restaurant : 1 plat AVEC recette, 1 plat SANS recette
    $pos = PointOfSale::create([
        'code' => 'R1',
        'slug' => 'resto-rank',
        'name' => 'Le Gourmet',
        'kind' => PointOfSale::KIND_RESTAURATION,
        'service_modes' => ['carte'],
        'services' => ['salle', 'stock'],
        'is_active' => true,
    ]);
    $cat = RestaurantMenuCategory::create([
        'point_of_sale_id' => $pos->id,
        'name' => 'Plats',
        'is_active' => true,
    ]);
    $ndole = RestaurantMenuItem::create([
        'point_of_sale_id' => $pos->id,
        'restaurant_menu_category_id' => $cat->id,
        'name' => 'Ndolé Royal',
        'price' => 750000,
        'type' => 'food',
        'is_active' => true,
    ]);
    $jus = RestaurantMenuItem::create([
        'point_of_sale_id' => $pos->id,
        'restaurant_menu_category_id' => $cat->id,
        'name' => 'Jus de Foléré',
        'price' => 200000,
        'type' => 'drink',
        'is_active' => true,
    ]);

    $pantryCat = RestaurantPantryCategory::create([
        'point_of_sale_id' => $pos->id,
        'name' => 'Vivres',
        'is_active' => true,
    ]);
    $pantryItem = RestaurantPantryItem::create([
        'point_of_sale_id' => $pos->id,
        'restaurant_pantry_category_id' => $pantryCat->id,
        'name' => 'Feuilles Ndolé',
        'unit' => 'kg',
        'current_stock' => 10,
        'min_stock' => 2,
        'average_cost' => 250000,
        'is_active' => true,
    ]);
    $recipe = RestaurantRecipe::create([
        'point_of_sale_id' => $pos->id,
        'name' => 'Fiche Ndolé Royal',
        'type' => RestaurantRecipe::TYPE_DISH,
        'restaurant_menu_item_id' => $ndole->id,
        'yield_quantity' => 1,
        'is_active' => true,
    ]);
    RestaurantRecipeLine::create([
        'restaurant_recipe_id' => $recipe->id,
        'restaurant_pantry_item_id' => $pantryItem->id,
        'quantity' => 1,
        'waste_percent' => 0,
    ]);

    $order = RestaurantCustomerOrder::create([
        'point_of_sale_id' => $pos->id,
        'table_number' => '5',
        'status' => 'served',
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'total_amount' => 1700000,
        'amount_paid' => 1700000,
        'placed_at' => '2026-10-12 12:00:00',
        'paid_at' => '2026-10-12 13:00:00',
        'paid_by' => $manager->id,
    ]);
    RestaurantCustomerOrderItem::create([
        'restaurant_customer_order_id' => $order->id,
        'menu_item_id' => $ndole->id,
        'item_name' => 'Ndolé Royal',
        'quantity' => 2,
        'unit_price' => 750000,
        'total_price' => 1500000,
    ]);
    RestaurantCustomerOrderItem::create([
        'restaurant_customer_order_id' => $order->id,
        'menu_item_id' => $jus->id,
        'item_name' => 'Jus de Foléré',
        'quantity' => 1,
        'unit_price' => 200000,
        'total_price' => 200000,
    ]);

    // Boutique + rapprochement StockItem par SKU
    $shopCat = ShopCategory::create(['name' => 'Artisanat', 'is_active' => true]);
    $shopProduct = ShopProduct::create([
        'shop_category_id' => $shopCat->id,
        'name' => 'Tissu Ndop',
        'sku' => 'BTQ-NDOP',
        'price' => 1000000,
        'stock_quantity' => 10,
        'reorder_level' => 2,
        'is_active' => true,
    ]);
    $stockCat = StockCategory::create(['name' => 'Boutique Stock', 'is_active' => true, 'tenant_id' => analyticsTenant()->id]);
    StockItem::create([
        'stock_category_id' => $stockCat->id,
        'name' => 'Tissu Ndop Stock',
        'reference' => 'BTQ-NDOP',
        'unit' => 'pcs',
        'current_stock' => 10,
        'min_stock' => 2,
        'average_cost' => 600000,
        'is_active' => true,
        'tenant_id' => analyticsTenant()->id,
    ]);
    $shopOrder = ShopOrder::create([
        'order_number' => 'SO-RANK-1',
        'total_items' => 2,
        'subtotal' => 2000000,
        'tax_amount' => 0,
        'total_amount' => 2000000,
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'paid_at' => '2026-10-14 11:00:00',
        'created_by' => $manager->id,
    ]);
    ShopOrderItem::create([
        'shop_order_id' => $shopOrder->id,
        'shop_product_id' => $shopProduct->id,
        'quantity' => 2,
        'unit_price' => 1000000,
        'item_total' => 2000000,
    ]);

    // Service Réception
    $srv = ServiceItem::create([
        'category' => 'laundry',
        'name' => 'Blanchisserie Express',
        'price' => 500000,
        'is_active' => true,
    ]);
    $recSale = ReceptionSale::create([
        'tenant_id' => analyticsTenant()->id,
        'sale_number' => 'RS-100',
        'user_id' => $manager->id,
        'payment_type' => 'direct',
        'payment_method' => 'cash',
        'payment_status' => 'paid',
        'subtotal' => 500000,
        'tax_amount' => 0,
        'total_amount' => 500000,
        'paid_at' => '2026-10-14 14:00:00',
    ]);
    ReceptionSaleItem::create([
        'reception_sale_id' => $recSale->id,
        'service_item_id' => $srv->id,
        'category' => 'laundry',
        'name' => 'Blanchisserie Express',
        'quantity' => 1,
        'unit_price' => 500000,
        'total_price' => 500000,
    ]);

    $response = $this->actingAs($manager)->get(route('analytics.rankings', ['period' => 'month']));

    $response->assertOk()
        ->assertSee('Ndolé Royal')
        ->assertSee('Jus de Foléré')
        ->assertSee('Tissu Ndop')
        ->assertSee('Demi-pension')
        ->assertSee('Blanchisserie Express');

    $rankings = $response->viewData('rankings');
    $ndoleRow = collect($rankings['restaurant']['top'])->firstWhere('name', 'Ndolé Royal');
    $jusRow = collect($rankings['restaurant']['top'])->firstWhere('name', 'Jus de Foléré');
    $ndopRow = collect($rankings['shop']['top'])->firstWhere('name', 'Tissu Ndop');

    // Ndolé : CA 1 500 000 - (2 * 250 000) = 1 000 000
    expect($ndoleRow['margin'])->toBe(1000000)
        // Jus sans recette => marge null sans erreur
        ->and($jusRow['margin'])->toBeNull()
        // Tissu Ndop : CA 2 000 000 - (2 * 600 000) = 800 000
        ->and($ndopRow['margin'])->toBe(800000);
});

test('les exports CSV encodent en UTF-8 BOM, neutralisent les formules et les impressions multi-vues repondent', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00'));

    $manager = analyticsManager();
    $room = createSellableRoom('Standard', 2500000);

    // Nom client commençant par '=' pour tester la neutralisation anti-injection CSV
    $client = Customer::factory()->create([
        'first_name' => '=SUM(1+1)',
        'last_name' => 'Test',
        'country' => 'CM',
    ]);
    Booking::create([
        'tenant_id' => analyticsTenant()->id,
        'room_id' => $room->id,
        'customer_id' => $client->id,
        'booking_number' => 'VB-EXP-1',
        'status' => BookingStatus::CHECKED_IN,
        'check_in' => '2026-10-10',
        'check_out' => '2026-10-12',
        'total_nights' => 2,
        'price_per_night' => 2500000,
        'total_room_amount' => 5000000,
        'total_amount' => 5000000,
        'paid_amount' => 5000000,
        'adults_count' => 1,
    ]);

    foreach (['overview', 'occupancy', 'clients', 'rankings'] as $dataset) {
        $csvRes = $this->actingAs($manager)->get(route('analytics.export', [
            'dataset' => $dataset,
            'period' => 'month',
        ]));

        $csvRes->assertOk();
        $content = $csvRes->streamedContent();
        expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue();

        if ($dataset === 'clients') {
            expect($content)->toContain("'=SUM(1+1) Test");
        }
    }

    foreach (['occupancy', 'clients', 'rankings'] as $section) {
        $this->actingAs($manager)
            ->get(route('analytics.print', ['section' => $section, 'period' => 'month']))
            ->assertOk();
    }
});
