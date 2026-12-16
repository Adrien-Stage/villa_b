<?php

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CashRegisterDisbursement;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBanquetPayment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Space;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['reporting.secret' => 'test-secret-reporting-123']);
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Zingana Test', 'is_active' => true]);
    activerModules(['api']);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('les endpoints reporting exigent le jeton secret et servent la synthese exacte avec plage personnalisee', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-15 10:00:00'));

    $this->getJson('/api/reporting/summary')->assertUnauthorized();

    $manager = User::factory()->create(['role' => 'manager']);
    $tenant = Tenant::firstOrFail();

    $rt = RoomType::create([
        'code' => 'STD', 'name' => 'Standard', 'base_capacity' => 2, 'max_capacity' => 2,
        'base_price' => 3000000, 'is_active' => true, 'tenant_id' => $tenant->id,
    ]);
    $room = Room::create([
        'room_type_id' => $rt->id, 'number' => '101', 'status' => RoomStatus::AVAILABLE,
        'is_active' => true, 'tenant_id' => $tenant->id,
    ]);
    $customer = Customer::factory()->create(['first_name' => 'Jean', 'last_name' => 'Njoya']);

    Booking::create([
        'tenant_id' => $tenant->id, 'room_id' => $room->id, 'customer_id' => $customer->id,
        'booking_number' => 'VB-API-1', 'status' => BookingStatus::CHECKED_OUT,
        'check_in' => '2026-11-10', 'check_out' => '2026-11-12', 'total_nights' => 2,
        'price_per_night' => 3000000, 'total_room_amount' => 6000000, 'total_amount' => 6000000,
        'adults_count' => 1,
    ]);

    Payment::create([
        'amount' => 6000050, 'currency' => 'XAF', 'method' => 'cash', 'status' => 'completed',
        'reference' => 'PAY-API-1', 'paid_at' => '2026-11-10 14:00:00',
    ]);

    $pos = PointOfSale::create([
        'code' => 'R1', 'slug' => 'r1', 'name' => 'Resto', 'kind' => PointOfSale::KIND_RESTAURATION,
        'service_modes' => ['carte'], 'services' => ['salle', 'banquet'], 'is_active' => true,
    ]);
    $space = Space::create([
        'point_of_sale_id' => $pos->id, 'name' => 'Salle', 'slug' => 'salle',
        'type' => 'salle_banquet', 'capacity' => 80, 'is_active' => true,
    ]);
    $banquet = RestaurantBanquet::create([
        'point_of_sale_id' => $pos->id, 'reference' => 'BQ-1', 'title' => 'Gala', 'client_name' => 'Client',
        'event_date' => '2026-11-11', 'space_id' => $space->id, 'covers' => 20,
        'price_per_cover' => 500000, 'total_amount' => 10000000, 'status' => 'confirmed', 'created_by' => $manager->id,
    ]);
    RestaurantBanquetPayment::create([
        'restaurant_banquet_id' => $banquet->id, 'reference' => 'BQP-1', 'kind' => 'deposit',
        'amount' => 1000000, 'payment_method' => 'cash', 'paid_by' => $manager->id, 'paid_at' => '2026-11-11 09:00:00',
    ]);

    Expense::create([
        'occurred_at' => '2026-11-11', 'category' => 'energie', 'label' => 'Facture ENEO',
        'amount' => 1500000, 'payment_method' => 'bank_transfer', 'recorded_by' => $manager->id,
    ]);

    $res = $this->withToken('test-secret-reporting-123')
        ->getJson('/api/reporting/summary?period=custom&from=2026-11-10&to=2026-11-11')
        ->assertOk();

    expect($res->json('revenue.hotel'))->toBe(6000050)
        ->and($res->json('revenue.banquet'))->toBe(1000000)
        ->and($res->json('revenue.total'))->toBe(7000050)
        ->and($res->json('expenses_total'))->toBe(1500000)
        ->and($res->json('net'))->toBe(5500050)
        ->and((float) $res->json('occupancy.period_rate'))->toBe(100.0)
        ->and($res->json('occupancy.revpar'))->toBe(3000025);
});

test('les endpoints finance et control remontent sessions de caisse, factures impayees, stock critique, gratuites et audit', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-15 10:00:00'));

    $manager = User::factory()->create(['role' => 'manager']);
    $tenant = Tenant::firstOrFail();

    $session = CashRegisterSession::create([
        'user_id' => $manager->id, 'module' => 'reception', 'status' => 'pending_review',
        'opened_at' => '2026-11-14 08:00:00', 'closed_at' => '2026-11-14 20:00:00',
        'opening_amount' => 1000000, 'theoretical_closing_amount' => 5000000,
        'actual_closing_amount' => 4950000, 'discrepancy_amount' => -50000,
        'closing_notes' => 'Billet manquant',
    ]);
    CashRegisterDisbursement::create([
        'cash_register_session_id' => $session->id, 'user_id' => $manager->id,
        'amount' => 6000000, 'reason' => 'Achat urgence carburant',
    ]);

    $rt = RoomType::create([
        'code' => 'STD2', 'name' => 'Standard 2', 'base_capacity' => 2, 'max_capacity' => 2,
        'base_price' => 4000000, 'is_active' => true, 'tenant_id' => $tenant->id,
    ]);
    $room = Room::create([
        'room_type_id' => $rt->id, 'number' => '102', 'status' => RoomStatus::AVAILABLE,
        'is_active' => true, 'tenant_id' => $tenant->id,
    ]);
    $customer = Customer::factory()->create(['first_name' => 'Paul', 'last_name' => 'Biya Test']);
    $booking = Booking::create([
        'tenant_id' => $tenant->id, 'room_id' => $room->id, 'customer_id' => $customer->id,
        'booking_number' => 'VB-API-INV', 'status' => BookingStatus::CHECKED_OUT,
        'check_in' => '2026-10-01', 'check_out' => '2026-10-02', 'total_nights' => 1,
        'price_per_night' => 4000000, 'total_room_amount' => 4000000, 'total_amount' => 4000000,
        'adults_count' => 1,
    ]);
    Invoice::create([
        'kind' => 'stay', 'booking_id' => $booking->id, 'customer_id' => $customer->id, 'invoice_number' => 'F-2026-0099',
        'invoice_date' => '2026-10-01', 'subtotal' => 4000000, 'tax_amount' => 0,
        'tourist_tax_amount' => 0, 'total_amount' => 4000000, 'paid_amount' => 1000000,
        'balance_due' => 3000000, 'status' => 'overdue',
    ]);

    $supplier = Supplier::create(['name' => 'Brasseries Test', 'code' => 'BRAS', 'is_active' => true]);
    SupplierInvoice::create([
        'supplier_id' => $supplier->id, 'number' => 'FF-001', 'invoice_date' => '2026-11-12',
        'due_date' => '2026-11-13', 'charge_account' => '601000', 'label' => 'Boissons',
        'amount_ttc' => 2500000, 'amount_ht' => 2500000, 'amount_vat' => 0,
        'net_payable' => 2500000, 'created_by' => $manager->id, 'tenant_id' => $tenant->id,
    ]);

    $cat = StockCategory::create(['name' => 'Boissons', 'is_active' => true, 'tenant_id' => $tenant->id]);
    StockItem::create([
        'stock_category_id' => $cat->id, 'name' => 'Eau minérale', 'reference' => 'EAU-01',
        'unit' => 'bouteille', 'current_stock' => 0, 'min_stock' => 10, 'average_cost' => 30000,
        'is_active' => true, 'tenant_id' => $tenant->id,
    ]);

    AuditLog::record($manager->id, 'update_price', 'Tarif modifié manuellement', 'rooms');

    $finance = $this->withToken('test-secret-reporting-123')
        ->getJson('/api/reporting/finance?period=month')
        ->assertOk();

    expect($finance->json('cash_sessions'))->toHaveCount(1)
        ->and($finance->json('cash_sessions.0.discrepancy'))->toBe(-50000)
        ->and($finance->json('receivables.total_due'))->toBe(3000000)
        ->and($finance->json('expenses.supplier_invoices_total'))->toBe(2500000);

    $control = $this->withToken('test-secret-reporting-123')
        ->getJson('/api/reporting/control?period=month')
        ->assertOk();

    expect($control->json('cash_discrepancies'))->toHaveCount(1)
        ->and($control->json('low_stock.0.name'))->toBe('Eau minérale')
        ->and($control->json('receivables.items.0.number'))->toBe('F-2026-0099')
        ->and(count($control->json('audit_logs')))->toBeGreaterThanOrEqual(1);
});
