<?php

/**
 * Écran du journal des encaissements.
 *
 * Le service existait sans que personne puisse l'ouvrir : la ventilation par
 * point de vente restait invisible, donc inutile.
 */

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBanquetPayment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ShopOrder;
use App\Models\User;
use App\Support\PointOfSaleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    activerModules(['comptabilite', 'accounting']);
    PointOfSaleCatalog::sync();
});

function encaisser(string $slug, int $montant, string $mode): void
{
    DB::table('payments')->insert([
        'point_of_sale_id' => PointOfSale::where('slug', $slug)->value('id'),
        'amount' => $montant,
        'method' => $mode,
        'reference' => 'PAY-'.random_int(1, 999999),
        'status' => 'completed',
        'currency' => 'XAF',
        'paid_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('le comptable ouvre le journal et y lit la ventilation', function () {
    encaisser('hotel', 73_200_00, 'cash');
    encaisser('restaurant', 17_500_00, 'orange_money');

    $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('Hôtel')
        ->assertSee('Restaurant')
        ->assertSee('Espèces')
        ->assertSee('Orange Money')
        ->assertSee('90 700 FCFA');   // le total, en francs
});

test('les recettes sans point de vente sont signalées, pas tues', function () {
    DB::table('payments')->insert([
        'point_of_sale_id' => null, 'amount' => 9_000_00, 'method' => 'cash',
        'reference' => 'PAY-X', 'status' => 'completed', 'currency' => 'XAF',
        'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.revenue_journal'))
        ->assertSee('Non rattaché')
        ->assertSee('recettes sans point de vente');
});

test("une période sans mouvement le dit plutôt que d'afficher un tableau vide", function () {
    $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.revenue_journal', ['from' => '2020-01-01', 'to' => '2020-01-02']))
        ->assertOk()
        ->assertSee('Aucun encaissement');
});

test('seuls les modes rencontrés font des colonnes', function () {
    encaisser('hotel', 1_000_00, 'cash');

    $reponse = $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.revenue_journal'));

    // Colonnes fixes Espèces / MTN Money / Orange Money / Carte / Virement sans colonne Mobile Money globale.
    $reponse->assertSee('Espèces')
        ->assertSee('MTN Money')
        ->assertSee('Orange Money')
        ->assertDontSee('Mobile Money')
        ->assertDontSee('Autre / Historique');
});

test('le filtre par date avancé supporte jour par défaut, jour précis, mois, période du/au et année', function () {
    $hotelId = PointOfSale::where('slug', 'hotel')->value('id');
    DB::table('payments')->insert([
        [
            'point_of_sale_id' => $hotelId, 'amount' => 10_000_00, 'method' => 'cash',
            'reference' => 'PAY-TODAY', 'status' => 'completed', 'currency' => 'XAF',
            'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'point_of_sale_id' => $hotelId, 'amount' => 25_000_00, 'method' => 'mtn_momo',
            'reference' => 'PAY-YESTERDAY', 'status' => 'completed', 'currency' => 'XAF',
            'paid_at' => now()->subDay(), 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ],
        [
            'point_of_sale_id' => $hotelId, 'amount' => 40_000_00, 'method' => 'orange_money',
            'reference' => 'PAY-LAST-MONTH', 'status' => 'completed', 'currency' => 'XAF',
            'paid_at' => now()->subMonthNoOverflow(), 'created_at' => now(), 'updated_at' => now(),
        ],
    ]);

    $accountant = User::factory()->create(['role' => 'accountant']);

    // Défaut : uniquement la date du jour
    $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('10 000 FCFA')
        ->assertDontSee('35 000 FCFA');

    // Jour précis d'hier
    $this->get(route('accounting.revenue_journal', ['mode' => 'day', 'date' => now()->subDay()->toDateString()]))
        ->assertOk()
        ->assertSee('25 000 FCFA');

    // Période du...au... couvrant hier et aujourd'hui
    $this->get(route('accounting.revenue_journal', [
        'mode' => 'range',
        'from' => now()->subDay()->toDateString(),
        'to' => now()->toDateString(),
    ]))
        ->assertOk()
        ->assertSee('35 000 FCFA');

    // Année entière
    $this->get(route('accounting.revenue_journal', ['mode' => 'year', 'year' => now()->year]))
        ->assertOk()
        ->assertSee(now()->subMonthNoOverflow()->year === now()->year ? '75 000 FCFA' : '35 000 FCFA');
});

test('chaque ligne affiche la référence facture cliquable, les banquets/buffets et gère les acomptes en attente', function () {
    $hotel = PointOfSale::where('slug', 'hotel')->first();
    $resto = PointOfSale::where('slug', 'restaurant')->first();
    $btq = PointOfSale::where('slug', 'boutique')->first();
    $user = User::factory()->create(['role' => 'accountant']);

    $customer = Customer::create([
        'first_name' => 'Paul', 'last_name' => 'Biya', 'phone' => '+237690000001',
    ]);
    $roomType = RoomType::create([
        'name' => 'Standard', 'code' => 'STD', 'base_capacity' => 2, 'max_capacity' => 2, 'base_price' => 3000000,
    ]);
    $room = Room::create([
        'room_type_id' => $roomType->id, 'number' => '202', 'floor' => 2, 'status' => 'available',
    ]);
    $bookingInvoiced = Booking::create([
        'booking_number' => 'BKG-INV-1', 'customer_id' => $customer->id, 'room_id' => $room->id,
        'check_in' => today(), 'check_out' => today()->addDay(), 'price_per_night' => 3000000,
        'total_room_amount' => 3000000, 'total_nights' => 1, 'total_amount' => 3000000,
        'paid_amount' => 3000000, 'balance_due' => 0, 'status' => 'completed',
    ]);
    $invoice = Invoice::create([
        'booking_id' => $bookingInvoiced->id, 'customer_id' => $customer->id,
        'invoice_number' => 'H-2026-0001', 'invoice_date' => today(),
        'subtotal' => 3000000, 'tax_amount' => 0, 'tourist_tax_amount' => 0,
        'total_amount' => 3000000, 'paid_amount' => 3000000, 'balance_due' => 0, 'status' => 'paid',
    ]);
    Payment::create([
        'booking_id' => $bookingInvoiced->id, 'point_of_sale_id' => $hotel->id, 'invoice_id' => $invoice->id,
        'customer_id' => $customer->id, 'amount' => 3000000, 'method' => 'mtn_momo',
        'reference' => 'PAY-1', 'status' => 'completed', 'currency' => 'XAF', 'paid_at' => now(),
    ]);

    // Acompte avant check-out sans facture émise
    $bookingPending = Booking::create([
        'booking_number' => 'BKG-PEND-1', 'customer_id' => $customer->id, 'room_id' => $room->id,
        'check_in' => today(), 'check_out' => today()->addDays(2), 'price_per_night' => 3000000,
        'total_room_amount' => 6000000, 'total_nights' => 2, 'total_amount' => 6000000,
        'paid_amount' => 1000000, 'balance_due' => 5000000, 'status' => 'confirmed',
    ]);
    Payment::create([
        'booking_id' => $bookingPending->id, 'point_of_sale_id' => $hotel->id,
        'customer_id' => $customer->id, 'amount' => 1000000, 'method' => 'orange_money',
        'reference' => 'PAY-2', 'status' => 'completed', 'currency' => 'XAF', 'paid_at' => now(),
    ]);

    // Banquet + Boutique + Restaurant
    $banquet = RestaurantBanquet::create([
        'point_of_sale_id' => $resto->id, 'reference' => 'B-2026-0001', 'title' => 'Gala annuel',
        'client_name' => 'Fondation Test', 'event_date' => today(), 'covers' => 50,
        'price_per_cover' => 1000000, 'extras_amount' => 0, 'total_amount' => 50000000,
        'status' => 'confirme', 'source' => 'sur_place', 'created_by' => $user->id,
    ]);
    RestaurantBanquetPayment::create([
        'restaurant_banquet_id' => $banquet->id, 'reference' => 'BQT-PAY-2026-0001',
        'kind' => 'acompte', 'amount' => 15000000, 'payment_method' => 'mtn_momo',
        'paid_by' => $user->id, 'paid_at' => now(),
    ]);
    $shopOrder = ShopOrder::create([
        'point_of_sale_id' => $btq->id, 'order_number' => 'BTQ-2026-0001', 'customer_name' => 'Alice Shop',
        'total_items' => 1, 'subtotal' => 500000, 'tax_amount' => 0, 'total_amount' => 500000,
        'payment_status' => 'paid', 'payment_method' => 'orange_money', 'paid_at' => now(), 'created_by' => $user->id,
    ]);

    $this->actingAs($user)
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('H-2026-0001')
        ->assertSee(route('editions.factures.show', ['type' => 'clients', 'invoice' => $invoice->id]))
        ->assertSee('Acompte — en attente de facture')
        ->assertSee('B-2026-0001')
        ->assertSee(route('editions.factures.show', ['type' => 'clients', 'invoice' => 'bqt-'.$banquet->id]))
        ->assertSee('BTQ-2026-0001')
        ->assertSee(route('editions.factures.show', ['type' => 'clients', 'invoice' => 'shop-'.$shopOrder->id]));
});

test('le contrôleur de gestion consulte le journal', function () {
    encaisser('hotel', 1_000_00, 'cash');

    $this->actingAs(User::factory()->create(['role' => 'controller']))
        ->get(route('accounting.revenue_journal'))->assertOk();
});

test("un rôle sans la comptabilité n'y accède pas", function () {
    expect($this->actingAs(User::factory()->create(['role' => 'housekeeping_staff']))
        ->get(route('accounting.revenue_journal'))->status())->not->toBe(200);
});

test("l'onglet figure dans la navigation du module", function () {
    encaisser('hotel', 1_000_00, 'cash');

    $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.cash'))
        ->assertSee('Journal des encaissements');
});

test('un acompte réservation sans point_of_sale_id historique est rattaché à son POS et non en Non rattaché', function () {
    $customer = Customer::create(['first_name' => 'Jean', 'last_name' => 'Acompte', 'phone' => '+237690000099']);
    $roomType = RoomType::create([
        'name' => 'Confort', 'code' => 'CNF', 'base_capacity' => 2, 'max_capacity' => 2, 'base_price' => 4000000,
    ]);
    $room = Room::create(['room_type_id' => $roomType->id, 'number' => '305', 'floor' => 3, 'status' => 'available']);
    $booking = Booking::create([
        'booking_number' => 'BKG-ACOMPTE-1', 'customer_id' => $customer->id, 'room_id' => $room->id,
        'check_in' => today(), 'check_out' => today()->addDays(2), 'price_per_night' => 4000000,
        'total_room_amount' => 8000000, 'total_nights' => 2, 'total_amount' => 8000000,
        'paid_amount' => 2500000, 'balance_due' => 5500000, 'status' => 'confirmed',
    ]);

    Payment::create([
        'booking_id' => $booking->id,
        'point_of_sale_id' => null,
        'customer_id' => $customer->id,
        'payment_origin' => Payment::ORIGIN_ACOMPTE_RESERVATION,
        'amount' => 2500000,
        'method' => 'mtn_momo',
        'reference' => 'PAY-ACOMPTE-1',
        'status' => 'completed',
        'currency' => 'XAF',
        'paid_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['role' => 'accountant']))
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('Jean Acompte')
        ->assertSee('Acompte — en attente de facture')
        ->assertSee('Hôtel')
        ->assertDontSee('text-amber-700">recettes sans point de vente', false);

    $journal = app(\App\Services\RevenueJournal::class)->forPeriod(now()->startOfDay(), now()->endOfDay());
    expect($journal['par_point_de_vente'])->not->toHaveKey('Non rattaché')
        ->and($journal['encaissements'][0]['point_de_vente'])->toBe('Hôtel');
});

test('le journal des encaissements propose et génère impression, PDF, Excel et CSV', function () {
    $hotel = PointOfSale::where('slug', 'hotel')->firstOrFail();
    $customer = Customer::create(['first_name' => 'Claudine', 'last_name' => 'Export', 'phone' => '+237690000111']);
    $roomType = RoomType::create([
        'name' => 'Standard', 'code' => 'STD-EXP', 'base_capacity' => 2, 'max_capacity' => 2, 'base_price' => 3000000,
    ]);
    $room = Room::create(['room_type_id' => $roomType->id, 'number' => '108', 'floor' => 1, 'status' => 'available']);
    $booking = Booking::create([
        'booking_number' => 'BKG-EXP-1', 'customer_id' => $customer->id, 'room_id' => $room->id,
        'check_in' => today(), 'check_out' => today()->addDay(), 'price_per_night' => 3000000,
        'total_room_amount' => 3000000, 'total_nights' => 1, 'total_amount' => 3000000,
        'paid_amount' => 3000000, 'balance_due' => 0, 'status' => 'completed',
    ]);
    $invoice = Invoice::create([
        'booking_id' => $booking->id, 'customer_id' => $customer->id,
        'invoice_number' => 'H-2026-0099', 'invoice_date' => today(),
        'subtotal' => 3000000, 'tax_amount' => 0, 'tourist_tax_amount' => 0,
        'total_amount' => 3000000, 'paid_amount' => 3000000, 'balance_due' => 0, 'status' => 'paid',
    ]);
    Payment::create([
        'booking_id' => $booking->id, 'point_of_sale_id' => $hotel->id, 'invoice_id' => $invoice->id,
        'customer_id' => $customer->id, 'amount' => 3000000, 'method' => 'orange_money',
        'reference' => 'PAY-EXP-1', 'status' => 'completed', 'currency' => 'XAF', 'paid_at' => now(),
    ]);

    $accountant = User::factory()->create(['role' => 'accountant']);
    $date = now()->toDateString();

    $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal', ['mode' => 'day', 'date' => $date]))
        ->assertOk()
        ->assertSee('Imprimer')
        ->assertSee('PDF')
        ->assertSee('Excel')
        ->assertSee('CSV');

    $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal.export', ['mode' => 'day', 'date' => $date, 'format' => 'impression']))
        ->assertOk()
        ->assertSee('Journal des encaissements')
        ->assertSee('H-2026-0099')
        ->assertSee('Claudine Export')
        ->assertSee('<th class="droite">Espèces</th>', false)
        ->assertSee('<th class="droite">Total</th>', false)
        ->assertSee('class="ligne-total"', false)
        ->assertDontSee('<tfoot>', false)
        ->assertSee('window.print()', false);

    $pdf = $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal.export', ['mode' => 'day', 'date' => $date, 'format' => 'pdf']))
        ->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');

    $excel = $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal.export', ['mode' => 'day', 'date' => $date, 'format' => 'excel']))
        ->assertOk();
    expect($excel->headers->get('content-type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $csv = $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal.export', ['mode' => 'day', 'date' => $date, 'format' => 'csv']))
        ->assertOk();
    expect($csv->headers->get('content-type'))->toContain('text/csv');
    $csvContent = $csv->streamedContent();
    expect($csvContent)->toContain('MTN Money (FCFA)')
        ->and($csvContent)->toContain('Orange Money (FCFA)')
        ->and($csvContent)->toContain('H-2026-0099')
        ->and($csvContent)->toContain('Claudine Export')
        ->and($csvContent)->toContain('30000');

    expect($this->actingAs(User::factory()->create(['role' => 'housekeeping_staff']))
        ->get(route('accounting.revenue_journal.export', ['format' => 'csv']))->status())->not->toBe(200);
});

test('une vente réception sans point_of_sale_id remonte sous Hôtel et mobile_money historique affiche un libellé explicite', function () {
    $accountant = User::factory()->create(['role' => 'accountant']);

    \App\Models\ReceptionSale::create([
        'point_of_sale_id' => null,
        'user_id' => $accountant->id,
        'sale_number' => 'DEMO-RS-9001',
        'customer_name' => 'Client Réception Test',
        'subtotal' => 2500000,
        'tax_amount' => 0,
        'total_amount' => 2500000,
        'payment_method' => 'mobile_money',
        'payment_status' => 'paid',
        'paid_at' => now(),
    ]);

    $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('DEMO-RS-9001')
        ->assertSee('Hôtel')
        ->assertSee('Mobile Money (ancien)')
        ->assertDontSee('Autre / Historique')
        ->assertDontSee('text-amber-700">recettes sans point de vente', false);
});

test('les mises sur note de chambre (room_charge) restaurant et boutique ne créent pas d encaissement ni de colonne Autres modes', function () {
    $accountant = User::factory()->create(['role' => 'accountant']);
    $resto = PointOfSale::where('slug', 'restaurant')->firstOrFail();
    $boutique = PointOfSale::where('slug', 'boutique')->firstOrFail();

    \App\Models\RestaurantCustomerOrder::create([
        'point_of_sale_id' => $resto->id,
        'table_number' => 'T1',
        'customer_name' => 'Client Hôtel',
        'status' => 'served',
        'payment_status' => 'paid',
        'payment_method' => 'room_charge',
        'total_amount' => 1700000,
        'amount_paid' => 1700000,
        'placed_at' => now(),
        'paid_at' => now(),
        'created_by' => $accountant->id,
    ]);

    ShopOrder::create([
        'point_of_sale_id' => $boutique->id,
        'order_number' => 'BTQ-RC-001',
        'customer_name' => 'Client Hôtel Boutique',
        'total_items' => 1,
        'subtotal' => 1200000,
        'tax_amount' => 0,
        'total_amount' => 1200000,
        'payment_status' => 'paid',
        'payment_method' => 'room_charge',
        'paid_at' => now(),
        'created_by' => $accountant->id,
    ]);

    // Un encaissement réel en espèces uniquement
    encaisser('restaurant', 500000, 'cash');

    $this->actingAs($accountant)
        ->get(route('accounting.revenue_journal'))
        ->assertOk()
        ->assertSee('5 000 FCFA')
        ->assertDontSee('Autres modes')
        ->assertDontSee('Client Hôtel');
});
