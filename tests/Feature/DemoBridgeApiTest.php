<?php

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Account;
use App\Models\BankStatement;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\NightAudit;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('orchestration.secret', 'demo-secret-token');
});

function createCompletedDemoBooking(Customer $customer, Room $room, User $user, string $date): Booking
{
    $booking = Booking::create([
        'booking_number' => 'DEMO-'.str_replace('-', '', $date).'-'.random_int(100, 999),
        'customer_id' => $customer->id,
        'room_id' => $room->id,
        'check_in' => $date,
        'check_out' => Carbon::parse($date)->addDay()->toDateString(),
        'actual_check_in' => $date.' 14:00:00',
        'actual_check_out' => Carbon::parse($date)->addDay()->toDateString().' 11:00:00',
        'total_nights' => 1,
        'price_per_night' => 3_500_000,
        'adults_count' => 1,
        'children_count' => 0,
        'status' => BookingStatus::COMPLETED->value,
        'total_room_amount' => 3_500_000, // 35 000 FCFA TTC
        'total_amount' => 3_500_000,
        'paid_amount' => 3_500_000,
        'balance_due' => 0,
        'created_by' => $user->id,
    ]);

    Payment::create([
        'booking_id' => $booking->id,
        'reference' => 'DEMO-PAY-'.$booking->id,
        'amount' => 3_500_000,
        'method' => 'bank_transfer',
        'status' => 'completed',
        'paid_at' => Carbon::parse($date)->addDay()->setTime(11, 5),
        'processed_by' => $user->id,
    ]);

    return $booking;
}

test('le canal passerelle demo exige un jeton d orchestration valide', function () {
    $this->postJson('/api/demo/finalize', [
        'start_date' => now()->subDays(3)->toDateString(),
        'end_date' => now()->toDateString(),
    ])->assertStatus(401);

    $this->withToken('bad-token')
        ->postJson('/api/demo/finalize', [
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => now()->toDateString(),
        ])->assertStatus(401);
});

test('finalize genere factures grand livre clotures immo rapprochement et purge laisse les ecritures reelles intactes', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $customer = Customer::create([
        'first_name' => 'Jean',
        'last_name' => 'Mbarga',
        'phone' => '+237690001122',
        'email' => 'j.mbarga@demo.test',
    ]);
    $roomType = RoomType::create([
        'name' => 'Chambre Confort',
        'code' => 'CNF',
        'base_price' => 3_500_000,
        'base_capacity' => 2,
        'max_capacity' => 2,
    ]);
    $room = Room::create([
        'room_type_id' => $roomType->id,
        'number' => '201',
        'floor' => 2,
        'status' => RoomStatus::AVAILABLE->value,
    ]);

    $realDate = now()->subDays(6)->toDateString();
    $demoDate = now()->subDays(3)->toDateString();
    $invoiceDate = Carbon::parse($demoDate)->addDay()->toDateString();

    // Une écriture RÉELLE antérieure (ne doit jamais être touchée par la purge démo)
    $realEntry = app(LedgerService::class)->post(
        Journal::SALES,
        Carbon::parse($realDate),
        'Vente réelle conservée',
        [
            ['account' => Account::CLIENTS, 'debit' => 1_000_000],
            ['account' => Account::REVENUE_ACCOMMODATION, 'credit' => 1_000_000],
        ]
    );

    $booking = createCompletedDemoBooking($customer, $room, $user, $demoDate);

    // Upload d'un média démo
    $this->withToken('demo-secret-token')
        ->postJson('/api/demo/assets', [
            'filename' => 'room_conf.jpg',
            'content_base64' => base64_encode('fake-jpeg-bytes'),
        ])
        ->assertOk()
        ->assertJsonPath('path', 'demo/room_conf.jpg');

    Storage::disk('public')->assertExists('demo/room_conf.jpg');

    // Finalisation démo : factures + grand livre + night audit + immo + relevé bancaire
    $res = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'start_date' => $demoDate,
            'end_date' => now()->toDateString(),
            'backfill_invoices' => true,
            'post_ledger' => true,
            'close_night_audits' => true,
            'evaluate_alerts' => false,
            'seed_bank_and_assets' => true,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $created = $res->json('created');

    expect($created['invoices'])->toHaveCount(1)
        ->and($created['journal_entries'])->not->toBeEmpty()
        ->and($created['night_audits'])->not->toBeEmpty()
        ->and($created['fixed_assets'])->toHaveCount(1)
        ->and($created['bank_statements'])->toHaveCount(1);

    // Vérification équilibre débit = crédit pour toutes les écritures créées
    $totals = JournalEntryLine::query()
        ->whereIn('journal_entry_id', $created['journal_entries'])
        ->selectRaw('SUM(debit) as debits, SUM(credit) as credits')
        ->first();
    expect((int) $totals->debits)->toBe((int) $totals->credits)
        ->and((int) $totals->debits)->toBeGreaterThan(0);

    // Facture liée au séjour démo
    $invoice = Invoice::find($created['invoices'][0]);
    expect($invoice->booking_id)->toBe($booking->id)
        ->and($invoice->invoice_date->toDateString())->toBe($invoiceDate);

    // Purge ciblée : supprime toutes les créations démo mais garde l'écriture réelle intacte
    $this->withToken('demo-secret-token')
        ->postJson('/api/demo/purge', [
            'journal_entry_ids' => $created['journal_entries'],
            'night_audit_ids' => $created['night_audits'],
            'fixed_asset_ids' => $created['fixed_assets'],
            'bank_statement_ids' => $created['bank_statements'],
            'clean_demo_assets' => true,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(JournalEntry::find($realEntry->id))->not->toBeNull()
        ->and(JournalEntry::whereIn('id', $created['journal_entries'])->count())->toBe(0)
        ->and(NightAudit::whereIn('id', $created['night_audits'])->count())->toBe(0)
        ->and(FixedAsset::whereIn('id', $created['fixed_assets'])->count())->toBe(0)
        ->and(BankStatement::whereIn('id', $created['bank_statements'])->count())->toBe(0);

    Storage::disk('public')->assertMissing('demo/room_conf.jpg');
});

test('finalize respecte post_ledger a false lorsque le module comptabilite est desactive', function () {
    $user = User::factory()->create();
    $customer = Customer::create([
        'first_name' => 'Paul',
        'last_name' => 'Atangana',
        'phone' => '+237691112233',
    ]);
    $roomType = RoomType::create([
        'name' => 'Standard',
        'code' => 'STD',
        'base_price' => 2_500_000,
        'base_capacity' => 2,
        'max_capacity' => 2,
    ]);
    $room = Room::create([
        'room_type_id' => $roomType->id,
        'number' => '101',
        'floor' => 1,
        'status' => RoomStatus::AVAILABLE->value,
    ]);

    $demoDate = now()->subDays(2)->toDateString();
    createCompletedDemoBooking($customer, $room, $user, $demoDate);

    $res = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'start_date' => $demoDate,
            'end_date' => now()->toDateString(),
            'backfill_invoices' => true,
            'post_ledger' => false,
            'close_night_audits' => false,
            'evaluate_alerts' => false,
            'seed_bank_and_assets' => false,
        ])
        ->assertOk();

    expect($res->json('created.invoices'))->toHaveCount(1)
        ->and($res->json('created.journal_entries'))->toBeEmpty()
        ->and($res->json('created.night_audits'))->toBeEmpty()
        ->and(JournalEntry::count())->toBe(0);
});

test('finalize supporte le decoupage par phases invoices ledger et extras sans doublons', function () {
    $user = User::factory()->create();
    $customer = Customer::create([
        'first_name' => 'Claire',
        'last_name' => 'Nkomo',
        'phone' => '+237692223344',
    ]);
    $roomType = RoomType::create([
        'name' => 'Standard',
        'code' => 'STD',
        'base_price' => 2_500_000,
        'base_capacity' => 2,
        'max_capacity' => 2,
    ]);
    $room = Room::create([
        'room_type_id' => $roomType->id,
        'number' => '102',
        'floor' => 1,
        'status' => RoomStatus::AVAILABLE->value,
    ]);

    $d1 = now()->subDays(3)->toDateString();
    $d2 = now()->subDays(2)->toDateString();
    createCompletedDemoBooking($customer, $room, $user, $d1);
    createCompletedDemoBooking($customer, $room, $user, $d2);

    // Phase 1a : 1ère facture limitée par invoice_limit = 1
    $inv1 = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'phase' => 'invoices',
            'invoice_limit' => 1,
            'start_date' => $d1,
            'end_date' => now()->toDateString(),
            'backfill_invoices' => true,
            'post_ledger' => false,
        ])
        ->assertOk();
    expect($inv1->json('stats.invoices'))->toBe(1)
        ->and($inv1->json('stats.remaining_invoices'))->toBe(1);

    // Phase 1b : 2e facture
    $inv2 = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'phase' => 'invoices',
            'invoice_limit' => 1,
            'start_date' => $d1,
            'end_date' => now()->toDateString(),
            'backfill_invoices' => true,
            'post_ledger' => false,
        ])
        ->assertOk();
    expect($inv2->json('stats.invoices'))->toBe(1)
        ->and($inv2->json('stats.remaining_invoices'))->toBe(0);

    // Phase 2 : tranche comptable + clôture
    $led = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'phase' => 'ledger',
            'start_date' => $d1,
            'end_date' => now()->toDateString(),
            'backfill_invoices' => false,
            'post_ledger' => true,
            'close_night_audits' => true,
        ])
        ->assertOk();
    expect($led->json('created.journal_entries'))->not->toBeEmpty()
        ->and($led->json('created.night_audits'))->not->toBeEmpty();

    // Phase 3 : extras (immobilisation + relevé bancaire)
    $ext = $this->withToken('demo-secret-token')
        ->postJson('/api/demo/finalize', [
            'phase' => 'extras',
            'start_date' => $d1,
            'end_date' => now()->toDateString(),
            'post_ledger' => true,
            'seed_bank_and_assets' => true,
            'evaluate_alerts' => false,
        ])
        ->assertOk();
    expect($ext->json('created.fixed_assets'))->toHaveCount(1)
        ->and($ext->json('created.bank_statements'))->toHaveCount(1);
});
