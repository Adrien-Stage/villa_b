<?php

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\PointOfSale;
use App\Models\ReceptionSale;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBuffetEntry;
use App\Models\RestaurantBuffetService;
use App\Models\RestaurantCustomerOrder;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ShopOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LedgerPostingService;
use App\Services\NightAuditService;
use App\Support\PointOfSaleCatalog;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-22 10:15:00'));
    activerModules(['comptabilite', 'accounting', 'ledger', 'editions']);
    RoleCatalog::sync();
    PointOfSaleCatalog::sync();
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Hôtel Test', 'is_active' => true]);
});

function ledgerUser(string $roleSlug, string $name = 'Agent Compta'): User
{
    $user = User::factory()->create(['role' => $roleSlug, 'name' => $name, 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', $roleSlug)->pluck('id'));

    return $user->fresh();
}

function sampleClientInvoice(Customer $customer): Invoice
{
    $rt = RoomType::create([
        'name' => 'Confort', 'code' => 'CNF', 'base_capacity' => 2, 'max_capacity' => 2, 'base_price' => 5000000,
    ]);
    $room = Room::create(['room_type_id' => $rt->id, 'number' => '101', 'floor' => 1, 'status' => 'available']);
    $booking = Booking::create([
        'booking_number' => 'BKG-LED-001',
        'customer_id' => $customer->id,
        'room_id' => $room->id,
        'check_in' => today()->subDays(2),
        'check_out' => today(),
        'price_per_night' => 5000000,
        'total_room_amount' => 10000000,
        'total_nights' => 2,
        'tax_amount' => 1925000,
        'tourist_tax_amount' => 200000,
        'total_amount' => 10200000,
        'paid_amount' => 0,
        'balance_due' => 10200000,
        'status' => 'completed',
    ]);

    return Invoice::create([
        'booking_id' => $booking->id,
        'customer_id' => $customer->id,
        'invoice_number' => 'H-2026-0042',
        'invoice_date' => today(),
        'subtotal' => 8075000,
        'tax_amount' => 1925000,
        'tourist_tax_amount' => 200000,
        'total_amount' => 10200000,
        'paid_amount' => 0,
        'balance_due' => 10200000,
        'status' => 'sent',
    ]);
}

test('le comptable et le responsable financier accèdent au formulaire et pré-remplissent depuis une facture client', function () {
    $customer = Customer::create(['first_name' => 'Marc', 'last_name' => 'Kamga', 'phone' => '+237690000010']);
    $invoice = sampleClientInvoice($customer);
    $shop = ShopOrder::create([
        'point_of_sale_id' => PointOfSale::where('slug', 'boutique')->value('id'),
        'order_number' => 'BTQ-2026-0011',
        'customer_id' => $customer->id,
        'customer_name' => 'Marc Kamga',
        'total_items' => 1,
        'subtotal' => 1000000,
        'tax_amount' => 0,
        'total_amount' => 1000000,
        'payment_status' => 'paid',
        'payment_method' => 'mtn_momo',
        'paid_at' => now(),
        'created_by' => ledgerUser('shop_cashier', 'Caissier')->id,
    ]);

    $accountant = ledgerUser('accountant', 'Claire Compta');
    $raf = ledgerUser('finance_manager', 'Henri RAF');
    $manager = ledgerUser('manager', 'Alain Manager');

    $this->actingAs($accountant)->get(route('accounting.ledger.journals'))
        ->assertOk()
        ->assertSee('Nouvelle écriture');

    $this->actingAs($accountant)->get(route('accounting.ledger.entry.create', ['invoice' => $invoice->id]))
        ->assertOk()
        ->assertSee('H-2026-0042')
        ->assertSee('BTQ-2026-0011')
        ->assertSee('Marc Kamga');

    $this->actingAs($raf)->getJson(route('accounting.ledger.entry.invoice_preset', ['invoice' => 'shop-'.$shop->id]))
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('number', 'BTQ-2026-0011')
        ->assertJsonPath('customer_id', $customer->id);

    // Lecture seule pour Manager : refusé en création
    $this->actingAs($manager)->getJson(route('accounting.ledger.entry.create'))->assertForbidden();
});

test('saisie en brouillon, modification avec traçabilité utilisateur/date/heure, validation et non-doublon à la clôture', function () {
    $customer = Customer::create(['first_name' => 'Nadine', 'last_name' => 'Fokam', 'phone' => '+237690000022']);
    $invoice = sampleClientInvoice($customer);

    $accountant = ledgerUser('accountant', 'Claire Compta');
    $raf = ledgerUser('finance_manager', 'Henri RAF');

    // 1. Saisie en brouillon liée à la facture client H-2026-0042
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::SALES,
        'entry_date' => '2026-12-22',
        'value_date' => '2026-12-22',
        'reference' => 'H-2026-0042',
        'label' => 'Hébergement — facture H-2026-0042',
        'invoice_key' => (string) $invoice->id,
        'action' => 'draft',
        'lines' => [
            ['account' => '411000', 'label' => 'Client Nadine Fokam', 'auxiliary_id' => $customer->id, 'center' => '', 'debit' => 102000, 'credit' => 0],
            ['account' => '706000', 'label' => 'Chambre HT', 'auxiliary_id' => '', 'center' => 'hebergement', 'debit' => 0, 'credit' => 80750],
            ['account' => '443100', 'label' => 'TVA', 'auxiliary_id' => '', 'center' => '', 'debit' => 0, 'credit' => 19250],
            ['account' => '447100', 'label' => 'Taxe séjour', 'auxiliary_id' => '', 'center' => '', 'debit' => 0, 'credit' => 2000],
        ],
    ])->assertRedirect();

    $entry = JournalEntry::latest('id')->firstOrFail();
    expect($entry->isDraft())->toBeTrue()
        ->and($entry->created_by)->toBe($accountant->id)
        ->and($entry->updated_by)->toBeNull()
        ->and($entry->source_type)->toBe(Invoice::class)
        ->and($entry->source_id)->toBe($invoice->id)
        ->and($entry->schema)->toBe(LedgerPostingService::SCHEMA_INVOICE);

    // Impossible de créer une seconde écriture pour la même facture active
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::SALES,
        'entry_date' => '2026-12-22',
        'label' => 'Doublon interdit',
        'invoice_key' => (string) $invoice->id,
        'action' => 'draft',
        'lines' => [
            ['account' => '411000', 'debit' => 5000, 'credit' => 0],
            ['account' => '706000', 'debit' => 0, 'credit' => 5000],
        ],
    ])->assertSessionHasErrors('invoice_key');

    // 2. Modification du brouillon par le RAF à une autre heure -> trace updated_by + last_edited_at + AuditLog
    $this->travelTo(Carbon::parse('2026-12-22 14:42:00'));

    $this->actingAs($raf)->put(route('accounting.ledger.entry.update', $entry), [
        'journal_code' => Journal::SALES,
        'entry_date' => '2026-12-22',
        'value_date' => '2026-12-22',
        'reference' => 'H-2026-0042',
        'label' => 'Hébergement corrigé — H-2026-0042',
        'invoice_key' => (string) $invoice->id,
        'action' => 'draft',
        'lines' => [
            ['account' => '411000', 'label' => 'Client Nadine Fokam', 'auxiliary_id' => $customer->id, 'center' => '', 'debit' => 105000, 'credit' => 0],
            ['account' => '706000', 'label' => 'Chambre HT ajustée', 'auxiliary_id' => '', 'center' => 'hebergement', 'debit' => 0, 'credit' => 83750],
            ['account' => '443100', 'label' => 'TVA', 'auxiliary_id' => '', 'center' => '', 'debit' => 0, 'credit' => 19250],
            ['account' => '447100', 'label' => 'Taxe séjour', 'auxiliary_id' => '', 'center' => '', 'debit' => 0, 'credit' => 2000],
        ],
    ])->assertRedirect(route('accounting.ledger.entry', $entry));

    $entry->refresh();
    expect($entry->label)->toBe('Hébergement corrigé — H-2026-0042')
        ->and($entry->updated_by)->toBe($raf->id)
        ->and($entry->last_edited_at?->format('Y-m-d H:i:s'))->toBe('2026-12-22 14:42:00')
        ->and($entry->totalDebit())->toBe(10500000);

    $this->actingAs($raf)->get(route('accounting.ledger.entry', $entry))
        ->assertOk()
        ->assertSee('Modifiée par')
        ->assertSee('Henri RAF')
        ->assertSee('22/12/2026 à 14:42')
        ->assertSee('H-2026-0042')
        ->assertSee('Historique de saisie et modifications');

    expect(AuditLog::where('event_type', 'ledger_entry_updated')->count())->toBe(1);

    // 3. Validation définitive puis clôture journalière sans doublon
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.validate', $entry))
        ->assertRedirect(route('accounting.ledger.entry', $entry));

    expect($entry->fresh()->isPosted())->toBeTrue();

    // Une écriture validée ne peut plus être modifiée ni supprimée directement
    $this->actingAs($raf)->get(route('accounting.ledger.entry.edit', $entry))
        ->assertRedirect(route('accounting.ledger.entry', $entry));
    $this->actingAs($raf)->delete(route('accounting.ledger.entry.destroy', $entry))
        ->assertRedirect();
    expect(JournalEntry::find($entry->id))->not->toBeNull();

    // Clôture journalière du jour : ne crée aucun doublon pour H-2026-0042
    $this->travelTo(Carbon::parse('2026-12-22 23:00:00'));
    app(NightAuditService::class)->run(today());

    expect(JournalEntry::where('source_type', Invoice::class)->where('source_id', $invoice->id)->count())->toBe(1);
});

test('contre-passer et recréer un brouillon sur une écriture validée puis refuser un déséquilibre', function () {
    $customer = Customer::create(['first_name' => 'Eric', 'last_name' => 'Mballa', 'phone' => '+237690000033']);
    $invoice = sampleClientInvoice($customer);
    $accountant = ledgerUser('accountant', 'Claire Compta');

    // Déséquilibre refusé
    $this->actingAs($accountant)
        ->from(route('accounting.ledger.entry.create'))
        ->post(route('accounting.ledger.entry.store'), [
            'journal_code' => Journal::SALES,
            'entry_date' => '2026-12-22',
            'label' => 'Déséquilibrée',
            'action' => 'draft',
            'lines' => [
                ['account' => '411000', 'debit' => 10000, 'credit' => 0],
                ['account' => '706000', 'debit' => 0, 'credit' => 9000],
            ],
        ])
        ->assertRedirect(route('accounting.ledger.entry.create'))
        ->assertSessionHasErrors('entry');

    // Saisie et validation immédiate
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::SALES,
        'entry_date' => '2026-12-22',
        'reference' => 'H-2026-0042',
        'label' => 'Vente validée initiale',
        'invoice_key' => (string) $invoice->id,
        'action' => 'validate',
        'lines' => [
            ['account' => '411000', 'auxiliary_id' => $customer->id, 'debit' => 102000, 'credit' => 0],
            ['account' => '706000', 'center' => 'hebergement', 'debit' => 0, 'credit' => 102000],
        ],
    ])->assertRedirect();

    $posted = JournalEntry::latest('id')->firstOrFail();
    expect($posted->isPosted())->toBeTrue();

    // Contre-passer & recréer un brouillon modifiable sans collision de contrainte unique
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.reverse_redraft', $posted), [
        'date' => '2026-12-22',
        'reason' => 'Correction imputation analytique client',
    ])->assertRedirect();

    $redraft = JournalEntry::latest('id')->firstOrFail();
    expect($posted->fresh()->isReversed())->toBeTrue()
        ->and($redraft->id)->not->toBe($posted->id)
        ->and($redraft->isDraft())->toBeTrue()
        ->and($redraft->source_type)->toBe(Invoice::class)
        ->and($redraft->source_id)->toBe($invoice->id)
        ->and($redraft->schema)->toStartWith('manual_correction_');
});

test('étape 1 choix du type de pièce, incrémentation globale S-0001, comptes Général/Tiers et échéance', function () {
    $accountant = ledgerUser('accountant', 'Claire Compta');
    $customer = Customer::create(['first_name' => 'Paul', 'last_name' => 'Tamo', 'phone' => '+237690000055']);
    $supplier = Supplier::create(['name' => 'Brasserie Test', 'category' => 'beverage', 'is_active' => true]);

    // Un compte tiers personnalisé ajouté au plan de comptes doit automatiquement apparaître sous "Tiers"
    $customTiers = Account::create([
        'code' => '411005',
        'label' => 'Clients grands comptes',
        'account_class' => 4,
        'is_collective' => false,
        'is_postable' => true,
        'is_active' => true,
    ]);
    expect($customTiers->isThirdParty())->toBeTrue();

    // Étape 1 sur /journaux et sans ?type= sur /ecritures/nouvelle
    $this->actingAs($accountant)->get(route('accounting.ledger.journals'))
        ->assertOk()
        ->assertSee('Achat')
        ->assertSee('Banque')
        ->assertSee('Caisse')
        ->assertSee('Opérations Diverses')
        ->assertSee('Vente');

    $this->actingAs($accountant)->get(route('accounting.ledger.entry.create'))
        ->assertOk()
        ->assertSee('Sélectionner le type de pièce à saisir')
        ->assertSee('Opérations Diverses');

    // Ouverture de l'étape 2 sur Vente (VT) : N° pièce S-0001 et date du jour par défaut
    $this->actingAs($accountant)->get(route('accounting.ledger.entry.create', ['type' => Journal::SALES]))
        ->assertOk()
        ->assertSee('Type : Vente (VT)')
        ->assertSee('S-0001')
        ->assertSee('2026-12-22');

    // 1re saisie (Vente -> S-0001)
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::SALES,
        'entry_date' => '2026-12-22',
        'invoice_number' => 'H-2026-0999',
        'due_date' => '2027-01-15',
        'label' => 'Vente facture client H-2026-0999',
        'action' => 'draft',
        'lines' => [
            [
                'account_kind' => 'tiers',
                'account' => '411005',
                'label' => 'Client grand compte',
                'auxiliary_type' => 'customer',
                'auxiliary_id' => $customer->id,
                'due_date' => '2027-01-15',
                'debit' => 50000,
                'credit' => 0,
            ],
            [
                'account_kind' => 'general',
                'account' => '706000',
                'label' => 'Prestation hébergement',
                'center' => 'hebergement',
                'due_date' => '',
                'debit' => 0,
                'credit' => 50000,
            ],
        ],
    ])->assertRedirect();

    $first = JournalEntry::latest('id')->firstOrFail()->load('lines');
    expect($first->piece_number)->toBe('S-0001')
        ->and($first->invoice_number)->toBe('H-2026-0999')
        ->and($first->due_date?->toDateString())->toBe('2027-01-15')
        ->and($first->journal->code)->toBe(Journal::SALES)
        ->and($first->lines->firstWhere('account_code', '411005')?->account_kind)->toBe('tiers')
        ->and($first->lines->firstWhere('account_code', '411005')?->due_date?->toDateString())->toBe('2027-01-15')
        ->and($first->lines->firstWhere('account_code', '706000')?->account_kind)->toBe('general');

    // 2e saisie sur Achat (AC) -> incrémente la même séquence S-0002 peu importe le type
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::PURCHASES,
        'entry_date' => '2026-12-22',
        'invoice_number' => 'FA-BR-2026-01',
        'label' => 'Achat boissons fournisseur',
        'action' => 'validate',
        'lines' => [
            ['account_kind' => 'general', 'account' => '601000', 'debit' => 30000, 'credit' => 0],
            ['account_kind' => 'tiers', 'account' => '401000', 'auxiliary_type' => 'supplier', 'auxiliary_id' => $supplier->id, 'debit' => 0, 'credit' => 30000],
        ],
    ])->assertRedirect();

    $second = JournalEntry::latest('id')->firstOrFail();
    expect($second->piece_number)->toBe('S-0002')
        ->and($second->journal->code)->toBe(Journal::PURCHASES)
        ->and($second->invoice_number)->toBe('FA-BR-2026-01')
        ->and($second->isPosted())->toBeTrue();

    // 3e saisie sur Banque (BQ) -> S-0003
    $this->actingAs($accountant)->post(route('accounting.ledger.entry.store'), [
        'journal_code' => Journal::BANK,
        'entry_date' => '2026-12-22',
        'invoice_number' => 'VIR-001',
        'label' => 'Encaissement virement client',
        'action' => 'draft',
        'lines' => [
            ['account_kind' => 'general', 'account' => '521000', 'debit' => 50000, 'credit' => 0],
            ['account_kind' => 'tiers', 'account' => '411005', 'debit' => 0, 'credit' => 50000],
        ],
    ])->assertRedirect();

    $third = JournalEntry::latest('id')->firstOrFail();
    expect($third->piece_number)->toBe('S-0003')
        ->and($third->journal->code)->toBe(Journal::BANK);

    // Vérifier l'affichage sur /journaux
    $this->actingAs($accountant)->get(route('accounting.ledger.journals'))
        ->assertOk()
        ->assertSee('S-0001')
        ->assertSee('S-0002')
        ->assertSee('S-0003')
        ->assertSee('H-2026-0999');
});

test('ouverture du formulaire sans erreur 500 avec toutes les sources POS et fournisseurs (buffet, banquet, restaurant, réception, boutique)', function () {
    $accountant = ledgerUser('accountant', 'Claire Compta');
    $customer = Customer::create(['first_name' => 'Aline', 'last_name' => 'Ngo', 'phone' => '+237690000088']);
    $supplier = Supplier::create(['name' => 'Fournisseur Complet', 'category' => 'food', 'is_active' => true]);

    $restoPos = PointOfSale::where('kind', PointOfSale::KIND_RESTAURATION)->firstOrFail();
    $banquetPos = PointOfSale::firstOrCreate(
        ['slug' => 'banquet'],
        ['code' => 'B', 'name' => 'Banquet', 'kind' => PointOfSale::KIND_BANQUET, 'series_prefix' => 'B-', 'is_active' => true, 'sort_order' => 4]
    );
    $hotelPos = PointOfSale::where('kind', PointOfSale::KIND_HEBERGEMENT)->firstOrFail();

    sampleClientInvoice($customer);

    $service = RestaurantBuffetService::create([
        'point_of_sale_id' => $restoPos->id,
        'service_date' => today(),
        'meal_service' => 'lunch',
        'adult_price' => 1500000,
        'status' => 'open',
    ]);
    $buffet = RestaurantBuffetEntry::create([
        'invoice_number' => 'BUF-2026-0001',
        'restaurant_buffet_service_id' => $service->id,
        'point_of_sale_id' => $restoPos->id,
        'adults' => 2,
        'amount' => 3000000,
        'payment_method' => 'cash',
    ]);
    $order = RestaurantCustomerOrder::create([
        'point_of_sale_id' => $restoPos->id,
        'order_number' => 'CMD-RES-001',
        'invoice_number' => 'RES-2026-0001',
        'customer_name' => 'Aline Ngo',
        'table_number' => '4',
        'total_amount' => 1200000,
        'amount_paid' => 1200000,
        'payment_status' => 'paid',
        'payment_method' => 'orange_money',
        'paid_at' => now(),
    ]);
    $banquet = RestaurantBanquet::create([
        'point_of_sale_id' => $banquetPos->id,
        'reference' => 'B-2026-0001',
        'title' => 'Séminaire Test',
        'customer_id' => $customer->id,
        'client_name' => 'Aline Ngo',
        'event_date' => today(),
        'covers' => 10,
        'price_per_cover' => 1000000,
        'total_amount' => 10000000,
        'status' => 'confirme',
    ]);
    ReceptionSale::create([
        'point_of_sale_id' => $hotelPos->id,
        'user_id' => $accountant->id,
        'sale_number' => 'H-2026-0099',
        'customer_id' => $customer->id,
        'subtotal' => 1000000,
        'tax_amount' => 0,
        'total_amount' => 1000000,
        'payment_status' => 'paid',
        'payment_method' => 'cash',
        'paid_at' => now(),
    ]);
    $supInv = SupplierInvoice::create([
        'supplier_id' => $supplier->id,
        'number' => 'FAC-FOUR-001',
        'invoice_date' => today(),
        'due_date' => today()->addDays(30),
        'charge_account' => '601000',
        'label' => 'Vivres frais',
        'amount_ttc' => 2500000,
        'amount_ht' => 2500000,
        'amount_vat' => 0,
        'net_payable' => 2500000,
    ]);

    foreach ([Journal::SALES, Journal::PURCHASES, Journal::BANK, Journal::CASH, Journal::MISC] as $type) {
        $this->actingAs($accountant)
            ->get(route('accounting.ledger.entry.create', ['type' => $type]))
            ->assertOk();
    }

    $this->actingAs($accountant)
        ->getJson(route('accounting.ledger.entry.invoice_preset', ['invoice' => 'buf-'.$buffet->id]))
        ->assertOk()
        ->assertJsonPath('number', 'BUF-2026-0001');

    $this->actingAs($accountant)
        ->getJson(route('accounting.ledger.entry.invoice_preset', ['invoice' => 'res-'.$order->id]))
        ->assertOk()
        ->assertJsonPath('number', 'RES-2026-0001');

    $this->actingAs($accountant)
        ->getJson(route('accounting.ledger.entry.invoice_preset', ['invoice' => 'bqt-'.$banquet->id]))
        ->assertOk()
        ->assertJsonPath('number', 'B-2026-0001');

    $this->actingAs($accountant)
        ->getJson(route('accounting.ledger.entry.invoice_preset', ['invoice' => 'sup-'.$supInv->id]))
        ->assertOk()
        ->assertJsonPath('number', 'FAC-FOUR-001');
});
