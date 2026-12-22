<?php

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\RestaurantCustomerOrder;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ShopOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PosInvoiceNumberService;
use App\Services\SupplierInvoiceService;
use App\Services\SupplierSettlement;
use App\Support\Navigation;
use App\Support\PointOfSaleCatalog;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    RoleCatalog::sync();
    $this->travelTo(now()->setDate(2026, 5, 20)->startOfDay());
    Tenant::query()->firstOrCreate(['id' => 1], ['name' => 'Établissement test', 'slug' => 'edition-test']);

    $this->roleUser = function (string $role): User {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([Role::query()->where('slug', $role)->value('id')]);

        return $user->fresh();
    };

    $this->customer = Customer::create([
        'first_name' => 'Aline',
        'last_name' => 'Simo',
        'email' => 'aline.simo@example.com',
        'phone' => '+237 600000001',
        'nationality' => 'Camerounaise',
        'is_vip' => false,
        'is_blacklisted' => false,
    ]);

    $roomType = RoomType::create([
        'name' => 'Standard',
        'code' => 'STD',
        'base_capacity' => 2,
        'max_capacity' => 2,
        'base_price' => 1000000,
    ]);
    $room = Room::create([
        'number' => '101',
        'room_type_id' => $roomType->id,
        'floor' => 1,
        'status' => 'available',
    ]);
    $this->booking = Booking::create([
        'booking_number' => 'BKG-EDITION-001',
        'customer_id' => $this->customer->id,
        'room_id' => $room->id,
        'check_in' => '2026-05-10',
        'check_out' => '2026-05-11',
        'price_per_night' => 1000000,
        'total_room_amount' => 1000000,
        'total_nights' => 1,
        'total_amount' => 1000000,
        'paid_amount' => 0,
        'balance_due' => 1000000,
        'status' => 'completed',
    ]);

    $this->makeClientInvoice = function (array $attributes = []): Invoice {
        static $sequence = 0;
        $sequence++;

        return Invoice::create(array_merge([
            'booking_id' => $this->booking->id,
            'customer_id' => $this->customer->id,
            'invoice_number' => sprintf('FAC-EDITION-%03d', $sequence),
            'invoice_date' => '2026-05-15',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'tourist_tax_amount' => 0,
            'total_amount' => 1000000,
            'paid_amount' => 0,
            'balance_due' => 1000000,
            'status' => 'sent',
        ], $attributes));
    };

    $this->supplier = Supplier::create(['name' => 'Fournitures du Centre', 'code' => 'FDC']);
    $this->makeSupplierInvoice = function (array $attributes = []): SupplierInvoice {
        static $sequence = 0;
        $sequence++;

        return SupplierInvoice::create(array_merge([
            'supplier_id' => $this->supplier->id,
            'number' => sprintf('FS-EDITION-%03d', $sequence),
            'invoice_date' => '2026-05-15',
            'charge_account' => '601000',
            'label' => 'Fournitures de bureau',
            'amount_ttc' => 1200000,
            'amount_ht' => 1000000,
            'amount_vat' => 200000,
            'net_payable' => 1200000,
            'created_by' => User::factory()->create(['is_active' => true])->id,
        ], $attributes));
    };
});

test('les comptables et responsables financiers ouvrent les deux listes canoniques', function () {
    $lodging = ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-HEBERGEMENT-001',
        'kind' => Invoice::KIND_SEJOUR,
    ]);
    $minibar = ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-MINIBAR-001',
        'kind' => Invoice::KIND_COMPLEMENTAIRE,
    ]);
    $supplier = ($this->makeSupplierInvoice)(['number' => 'FS-FOURNISSEUR-001']);

    $accountant = ($this->roleUser)('accountant');
    expect(collect(Navigation::getLauncherGroups($accountant))
        ->firstWhere('id', 'editions')['url'])->toBe(route('editions.index'));

    $this->actingAs($accountant)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('editions.index').'"', false);

    $this->get(route('editions.index'))
        ->assertOk()
        ->assertSee('Factures clients et fournisseurs')
        ->assertSee('href="'.route('editions.factures.index').'"', false);

    $this->get(route('editions.factures.index', ['tab' => 'clients']))
        ->assertOk()
        ->assertSee('href="'.route('editions.index').'"', false)
        ->assertSee($lodging->invoice_number)
        ->assertSee($minibar->invoice_number)
        ->assertDontSee($supplier->number);

    $this->get(route('editions.factures.index', ['tab' => 'fournisseurs']))
        ->assertOk()
        ->assertSee($supplier->number)
        ->assertDontSee($lodging->invoice_number);

    $financeManager = ($this->roleUser)('finance_manager');
    $this->actingAs($financeManager)
        ->get(route('editions.factures.index', ['tab' => 'clients']))
        ->assertOk();
});

test('les filtres de dates incluent les bornes, et les critères de recherche s’appliquent en base', function () {
    ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-BORNE-DEBUT',
        'invoice_date' => '2026-05-10',
        'status' => 'paid',
    ]);
    ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-BORNE-FIN',
        'invoice_date' => '2026-05-12',
        'status' => 'paid',
    ]);
    ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-HORS-PERIODE',
        'invoice_date' => '2026-05-13',
        'status' => 'paid',
    ]);

    $this->actingAs(($this->roleUser)('accountant'))
        ->get(route('editions.factures.index', [
            'tab' => 'clients',
            'from' => '2026-05-10',
            'to' => '2026-05-12',
            'q' => 'Simo Aline',
            'service' => 'hebergement',
            'status' => 'paid',
        ]))
        ->assertOk()
        ->assertSee('FAC-BORNE-DEBUT')
        ->assertSee('FAC-BORNE-FIN')
        ->assertDontSee('FAC-HORS-PERIODE');

    $this->get(route('editions.factures.index', [
        'tab' => 'clients',
        'date' => '2026-05-12',
    ]))
        ->assertOk()
        ->assertSee('FAC-BORNE-FIN')
        ->assertDontSee('FAC-BORNE-DEBUT');

    $this->get(route('editions.factures.index', [
        'tab' => 'clients',
        'from' => '2026-05-13',
        'to' => '2026-05-12',
    ]))->assertRedirect()->assertSessionHasErrors('to');
});

test('le détail client présente les lignes, taxes, paiements et la pièce jointe sans action de modification', function () {
    $accountant = ($this->roleUser)('accountant');
    $invoice = ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-DETAIL-CLIENT',
        'subtotal' => 1000000,
        'tax_amount' => 200000,
        'total_amount' => 1200000,
        'paid_amount' => 400000,
        'balance_due' => 800000,
        'pdf_path' => 'invoices/FAC-DETAIL-CLIENT.pdf',
    ]);

    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'description' => 'Dîner',
        'quantity' => 2,
        'unit_price' => 500000,
        'total_price' => 1000000,
        'tax_rate' => 19.25,
        'tax_amount' => 200000,
        'category' => 'restaurant',
    ]);
    Payment::create([
        'invoice_id' => $invoice->id,
        'booking_id' => $this->booking->id,
        'customer_id' => $this->customer->id,
        'amount' => 400000,
        'method' => 'cash',
        'status' => 'completed',
        'paid_at' => '2026-05-16 10:30:00',
        'processed_by' => $accountant->id,
        'reference' => 'PAY-FAC-DETAIL',
    ]);
    Storage::fake(config('filesystems.default'));
    Storage::disk(config('filesystems.default'))->put($invoice->pdf_path, 'PDF de test');

    $this->actingAs($accountant)
        ->get(route('editions.factures.show', [
            'type' => 'clients',
            'invoice' => $invoice->id,
            'tab' => 'clients',
            'date' => '2026-05-15',
            'clients_page' => 2,
        ]))
        ->assertOk()
        ->assertSee('Aline Simo')
        ->assertSee('Réservation BKG-EDITION-001')
        ->assertSee('Auteur de la facture')
        ->assertSee('Non enregistré sur la facture')
        ->assertSee('Dîner')
        ->assertSee('Restaurant')
        ->assertSee('19,25')
        ->assertSee('PAY-FAC-DETAIL')
        ->assertSee('Ouvrir la facture PDF')
        ->assertSee(route('editions.factures.index', [
            'tab' => 'clients',
            'date' => '2026-05-15',
            'clients_page' => 2,
        ]))
        ->assertDontSee('Encaisser')
        ->assertDontSee('Enregistrer le règlement');
});

test('la pagination conserve son onglet et les factures fournisseurs signalent les données absentes', function () {
    for ($index = 1; $index <= 16; $index++) {
        ($this->makeClientInvoice)([
            'invoice_number' => sprintf('FAC-PAGE-%02d', $index),
            'invoice_date' => sprintf('2026-05-%02d', $index),
        ]);
    }

    $accountant = ($this->roleUser)('accountant');
    $this->actingAs($accountant)
        ->get(route('editions.factures.index', [
            'tab' => 'clients',
            'q' => 'FAC-PAGE',
            'clients_page' => 2,
        ]))
        ->assertOk()
        ->assertSee('FAC-PAGE-01')
        ->assertDontSee('FAC-PAGE-16');

    $supplierInvoice = ($this->makeSupplierInvoice)([
        'number' => 'FS-DETAIL-001',
        'label' => 'Papeterie',
    ]);

    $this->get(route('editions.factures.index', [
        'tab' => 'fournisseurs',
        'q' => 'Fournitures du Centre',
        'service' => 'non_renseigne',
        'status' => 'draft',
    ]))
        ->assertOk()
        ->assertSee($supplierInvoice->number);

    $detail = route('editions.factures.show', [
        'type' => 'fournisseurs',
        'invoice' => $supplierInvoice->id,
        'tab' => 'fournisseurs',
        'q' => 'FS-DETAIL',
    ]);

    $this->get($detail)
        ->assertOk()
        ->assertSee('Papeterie')
        ->assertSee('Fournitures du Centre')
        ->assertSee('Non comptabilisée')
        ->assertSee('Les lignes avec désignation, quantité et prix unitaire')
        ->assertSee('ne sont pas stockées pour les factures fournisseurs')
        ->assertSee('Aucune remise distincte ni pièce jointe n’est enregistrée')
        ->assertSee(route('editions.factures.index', [
            'tab' => 'fournisseurs',
            'q' => 'FS-DETAIL',
        ]))
        ->assertDontSee('Enregistrer le règlement');
});

test('le statut fournisseur et son filtre reflètent les soldes comptabilisés', function () {
    $invoice = app(SupplierInvoiceService::class)->record([
        'supplier' => $this->supplier,
        'number' => 'FS-PARTIELLE',
        'invoice_date' => Carbon::parse('2026-05-15'),
        'charge_account' => '601000',
        'label' => 'Facture partiellement réglée',
        'amount_ttc' => 1200000,
    ]);
    app(SupplierSettlement::class)->pay($invoice, Carbon::today(), 400000, 'cash', 'PAY-PARTIEL');

    $this->actingAs(($this->roleUser)('accountant'));
    $this->get(route('editions.factures.index', [
        'tab' => 'fournisseurs',
        'status' => 'partial',
    ]))
        ->assertOk()
        ->assertSee('FS-PARTIELLE')
        ->assertSee('Partiellement réglée');

    app(SupplierSettlement::class)->pay($invoice, Carbon::today(), 800000, 'cash', 'PAY-SOLDE');
    $this->get(route('editions.factures.index', [
        'tab' => 'fournisseurs',
        'status' => 'paid',
    ]))
        ->assertOk()
        ->assertSee('FS-PARTIELLE')
        ->assertSee('Réglée');
});

test('un utilisateur sans droit est refusé par URL et les PDF restent protégés', function () {
    $invoice = ($this->makeClientInvoice)([
        'invoice_number' => 'FAC-PDF-001',
        'pdf_path' => 'invoices/FAC-PDF-001.pdf',
    ]);
    $supplierInvoice = ($this->makeSupplierInvoice)(['number' => 'FS-PRIVE-001']);
    $outsider = ($this->roleUser)('reception');

    $this->actingAs($outsider)
        ->getJson(route('editions.factures.index'))
        ->assertForbidden();

    $this->getJson(route('editions.factures.show', ['type' => 'clients', 'invoice' => $invoice->id]))
        ->assertForbidden();
    $this->getJson(route('editions.factures.show', [
        'type' => 'fournisseurs',
        'invoice' => $supplierInvoice->id,
    ]))->assertForbidden();
    $this->getJson(route('editions.factures.attachment', ['invoice' => $invoice->id]))
        ->assertForbidden();

    Storage::fake(config('filesystems.default'));
    Storage::disk(config('filesystems.default'))->put($invoice->pdf_path, 'PDF de test');

    $this->actingAs(($this->roleUser)('accountant'))
        ->get(route('editions.factures.attachment', ['invoice' => $invoice->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('éditions factures clients regroupe tous les POS par point de vente et reste accessible au contrôleur et au manager', function () {
    PointOfSaleCatalog::sync();
    $btqPos = PointOfSale::where('slug', 'boutique')->first();
    $restoPos = PointOfSale::where('slug', 'restaurant')->first();
    $accountant = ($this->roleUser)('accountant');

    $lodging = ($this->makeClientInvoice)(['invoice_number' => 'H-2026-0001', 'kind' => Invoice::KIND_SEJOUR]);

    $shopOrder = ShopOrder::create([
        'point_of_sale_id' => $btqPos->id, 'order_number' => 'BTQ-2026-0001', 'customer_name' => 'Jean Boutique',
        'total_items' => 1, 'subtotal' => 750000, 'tax_amount' => 0, 'total_amount' => 750000,
        'payment_status' => 'paid', 'payment_method' => 'mtn_momo', 'paid_at' => now(), 'created_by' => $accountant->id,
    ]);
    $restoOrder = RestaurantCustomerOrder::create([
        'invoice_number' => 'RES-2026-0001', 'point_of_sale_id' => $restoPos->id, 'table_number' => 'T4',
        'customer_name' => 'Marie Table', 'status' => 'served', 'payment_status' => 'paid',
        'payment_method' => 'orange_money', 'total_amount' => 1200000, 'amount_paid' => 1200000,
        'placed_at' => now(), 'paid_at' => now(), 'created_by' => $accountant->id,
    ]);

    foreach (['accountant', 'controller', 'manager'] as $roleSlug) {
        $viewer = ($this->roleUser)($roleSlug);
        $this->actingAs($viewer)
            ->get(route('editions.factures.index', ['tab' => 'clients']))
            ->assertOk()
            ->assertSee('H-2026-0001')
            ->assertSee('BTQ-2026-0001')
            ->assertSee('RES-2026-0001')
            ->assertSee('Boutique')
            ->assertSee('Restaurant');

        $this->get(route('editions.factures.show', ['type' => 'clients', 'invoice' => 'shop-'.$shopOrder->id]))
            ->assertOk()
            ->assertSee('BTQ-2026-0001')
            ->assertSee('Jean Boutique')
            ->assertSee('MTN Money');

        $this->get(route('editions.factures.show', ['type' => 'clients', 'invoice' => 'res-'.$restoOrder->id]))
            ->assertOk()
            ->assertSee('RES-2026-0001')
            ->assertSee('Marie Table')
            ->assertSee('Orange Money');
    }

    // Filtre par POS boutique uniquement
    $this->actingAs($accountant)
        ->get(route('editions.factures.index', ['tab' => 'clients', 'pos' => 'pos_'.$btqPos->id]))
        ->assertOk()
        ->assertSee('BTQ-2026-0001')
        ->assertDontSee($lodging->invoice_number)
        ->assertDontSee('RES-2026-0001');
});

test('génération séquentielle préfixée par POS partagée entre Hébergement et POS Réception', function () {
    PointOfSaleCatalog::sync();
    $svc = app(PosInvoiceNumberService::class);
    $year = now()->year;

    $firstHotel = $svc->forHebergement();
    expect($firstHotel)->toBe("H-{$year}-0001");

    Invoice::create([
        'booking_id' => $this->booking->id, 'customer_id' => $this->customer->id,
        'invoice_number' => $firstHotel, 'invoice_date' => today(),
        'subtotal' => 100000, 'tax_amount' => 0, 'tourist_tax_amount' => 0,
        'total_amount' => 100000, 'paid_amount' => 100000, 'balance_due' => 0, 'status' => 'paid',
    ]);

    // POS Réception partage la même série H-AAAA-NNNN
    $secondFromReceptionPos = $svc->forHebergement();
    expect($secondFromReceptionPos)->toBe("H-{$year}-0002")
        ->and($svc->forMinibar())->toBe("MB-{$year}-0001")
        ->and($svc->forBanquet())->toBe("B-{$year}-0001")
        ->and($svc->forRestaurant())->toBe("RES-{$year}-0001")
        ->and($svc->forShop())->toBe("BTQ-{$year}-0001");
});
