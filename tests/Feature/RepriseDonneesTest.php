<?php

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\HousekeepingAssignment;
use App\Models\HousekeepingLog;
use App\Models\Intervention;
use App\Models\JournalEntry;
use App\Models\NightAudit;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\PurchaseOrder;
use App\Models\RecoveryArchive;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Models\RecoveryMapping;
use App\Models\RestaurantCustomerOrder;
use App\Models\Role;
use App\Models\Room;
use App\Models\ShopCategory;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\PermissionResolver;
use App\Services\Reprise\RepriseApplicationService;
use App\Services\Reprise\RepriseCaseService;
use App\Services\Reprise\RepriseImportService;
use App\Services\Reprise\ReprisePreviewService;
use App\Support\RoleCatalog;
use Database\Seeders\RoomSeeder;
use Database\Seeders\RoomTypeSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed([
        TenantSeeder::class,
        RoomTypeSeeder::class,
        RoomSeeder::class,
    ]);
    RoleCatalog::sync();
    activerModules([
        'hebergement', 'reservations', 'clients', 'restaurant',
        'shop', 'housekeeping', 'economat', 'accounting', 'comptabilite', 'ledger',
    ]);
});

function utilisateurAvecRole(string $slug, string $name = 'Agent Test'): User
{
    $user = User::factory()->create(['name' => $name, 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', $slug)->pluck('id'));

    return $user->fresh();
}

// ─── SOCLE P0 : RBAC, SoD, DOUBLONS, CONFLITS, CARNETS & JUSTIFICATIFS ─────

test('séparation des tâches stricte : contrôleur lecture seule, support privé d\'annexes, chef limité à son service et finance seule pour les flux monétaires', function () {
    $controller = utilisateurAvecRole('controller', 'Contrôleur');
    $support = utilisateurAvecRole('support', 'Support');
    $receptionChief = utilisateurAvecRole('reception_chief', 'Chef Réception');
    $accountant = utilisateurAvecRole('accountant', 'Comptable');

    $caseService = app(RepriseCaseService::class);
    $dossier = $caseService->createCase([
        'title' => 'Bascule test RBAC',
        'type' => RecoveryCase::TYPE_MIGRATION,
        'source_system' => 'legacy_pms',
    ], $accountant);

    $att = $caseService->storeAttachment(
        UploadedFile::fake()->create('carnet.pdf', 120, 'application/pdf'),
        $accountant,
        $dossier,
        null,
        'Scan carnet papier'
    );

    // Contrôleur : consulte tout, n'écrit rien
    $this->actingAs($controller)->get(route('reprise.dossiers.index'))->assertOk();
    $this->actingAs($controller)->get(route('reprise.dossiers.show', $dossier))->assertOk();
    $this->actingAs($controller)->get(route('reprise.mappings.index'))->assertOk();
    $this->actingAs($controller)->get(route('reprise.archive.index'))->assertOk();
    $this->actingAs($controller)->postJson(route('reprise.dossiers.store'), [
        'title' => 'Refusé', 'type' => 'outage',
    ])->assertForbidden();
    expect(RecoveryCase::where('title', 'Refusé')->exists())->toBeFalse();

    // Support : privé d'accès aux justificatifs privés
    $this->actingAs($support)->getJson(route('reprise.justificatifs.show', [$dossier, $att]))->assertForbidden();

    // Comptable télécharge le justificatif -> journal d'audit + Cache-Control privé
    $dl = $this->actingAs($accountant)->get(route('reprise.justificatifs.show', [$dossier, $att]));
    $dl->assertOk();
    expect($dl->headers->get('Cache-Control'))->toContain('no-store');
    expect(AuditLog::where('event_type', 'reprise_download')->exists())->toBeTrue();

    // Chef de réception ne peut pas appliquer une pièce restaurant ni une pièce financière open_stay
    $itemFinancier = app(RepriseImportService::class)->buildManualItem($dossier, [
        'document_type' => RecoveryItem::DOC_OPEN_STAY,
        'external_reference' => 'STAY-SOD-1',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 120000,
        'payload' => ['room_number' => '101', 'check_in' => now()->toDateString(), 'check_out' => now()->addDays(2)->toDateString(), 'price_per_night_fcfa' => 60000],
    ], $receptionChief);

    $appService = app(RepriseApplicationService::class);
    $appService->validateItem($itemFinancier, $receptionChief);

    expect(fn () => $appService->applyItem($itemFinancier->fresh(), $receptionChief))
        ->toThrow(AuthorizationException::class);

    // Le comptable applique bien la pièce financière
    $applied = $appService->applyItem($itemFinancier->fresh(), $accountant);
    expect($applied->status)->toBe(RecoveryItem::STATUS_APPLIED);
});

test('détection stricte des doublons, conflits sur empreinte SHA-256 et trous de numéros sur carnets', function () {
    $manager = utilisateurAvecRole('manager');
    $case = app(RepriseCaseService::class)->createCase([
        'title' => 'Panne 01/12',
        'type' => RecoveryCase::TYPE_OUTAGE,
        'source_system' => 'carnets_panne',
    ], $manager);

    $register = app(RepriseCaseService::class)->addRegister($case, [
        'service' => 'restaurant',
        'source_name' => 'Carnet Restaurant #1',
        'series_code' => 'TKT',
        'expected_start_number' => 10,
        'expected_end_number' => 13,
    ], $manager);

    $imports = app(RepriseImportService::class);
    $item10 = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_RESTAURANT_TICKET,
        'recovery_register_id' => $register->id,
        'external_reference' => 'TKT-10',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 15000,
        'payload' => ['table_number' => 'T1', 'notes' => 'Table 1'],
    ], $manager);

    $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_RESTAURANT_TICKET,
        'recovery_register_id' => $register->id,
        'external_reference' => 'TKT-12',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 9000,
        'payload' => ['table_number' => 'T2'],
    ], $manager);

    // Trous de numéros : 11 et 13 manquent !
    expect($register->missingNumbers())->toBe([11, 13]);

    // Même référence + même payload -> refus doublon strict
    expect(fn () => $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_RESTAURANT_TICKET,
        'external_reference' => 'TKT-10',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 15000,
        'payload' => ['table_number' => 'T1', 'notes' => 'Table 1'],
    ], $manager))->toThrow(InvalidArgumentException::class);

    // Import CSV avec contenu modifié sur TKT-10 -> classé en conflit à arbitrer sans écraser
    $csv = "external_reference;business_date;table_number;amount_fcfa\nTKT-10;".now()->toDateString().";T1;18000\nTKT-11;".now()->toDateString().";T3;7500\n";
    $file = UploadedFile::fake()->createWithContent('tickets.csv', $csv);
    $analysis = $imports->analyzeUploadedFile($file, $case, RecoveryItem::DOC_RESTAURANT_TICKET);

    expect($analysis['summary']['conflict'])->toBe(1)
        ->and($analysis['summary']['ready'])->toBe(1)
        ->and(RestaurantCustomerOrder::count())->toBe(0); // aperçu = zéro écriture métier

    $commit = $imports->commitAnalyzedRows($case, $analysis['rows'], $manager, $register->id);
    expect($commit['created'])->toBe(1)
        ->and($commit['conflicts'])->toBe(1);

    // Numéro 11 désormais saisi -> il ne manque plus que 13
    expect($register->missingNumbers())->toBe([13]);

    // Arbitrage du conflit : maintenir l'original en brouillon puis éventuellement l'annuler
    $conflictItem = RecoveryItem::where('status', RecoveryItem::STATUS_CONFLICT)->firstOrFail();
    $resolvedDraft = app(RepriseApplicationService::class)->resolveConflict($conflictItem, 'keep_draft', $manager, 'Original conservé');
    expect($resolvedDraft->status)->toBe(RecoveryItem::STATUS_DRAFT)
        ->and($item10->fresh()->status)->toBe(RecoveryItem::STATUS_DRAFT);
});

// ─── MIGRATION P1 : SÉJOURS OUVERTS, STOCKS, BONS PARTIELS, À-NOUVEAUX ────────

test('migration P1 : séjour en cours 120 000 FCFA avec acompte 40 000 FCFA solde 80 000 sans gonfler le tiroir caisse, et idempotence absolue', function () {
    $accountant = utilisateurAvecRole('accountant');
    $room = Room::where('number', '101')->firstOrFail();

    // Caisse ouverte aujourd'hui avec 0 FCFA
    $session = CashRegisterSession::create([
        'user_id' => $accountant->id,
        'module' => 'bookings',
        'opening_amount' => 0,
        'status' => 'open',
        'opened_at' => now(),
    ]);

    $case = app(RepriseCaseService::class)->createCase([
        'title' => 'Migration complète hôtel',
        'type' => RecoveryCase::TYPE_MIGRATION,
        'source_system' => 'ancien_pms',
        'cutover_at' => now()->subDay(),
    ], $accountant);

    $item = app(RepriseImportService::class)->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_OPEN_STAY,
        'external_reference' => 'STAY-MIG-120K',
        'business_date' => now()->subDays(2)->toDateString(),
        'amount_fcfa' => 120000,
        'deposit_fcfa' => 40000,
        'cash_handling' => RecoveryItem::CASH_OPENING_INCLUDED,
        'payload' => [
            'room_number' => $room->number,
            'customer_first_name' => 'Amina',
            'customer_last_name' => 'Ndiaye',
            'check_in' => now()->subDays(2)->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
            'price_per_night_fcfa' => 40000,
            'deposit_paid_fcfa' => 40000,
        ],
    ], $accountant);

    // Contrôle à blanc (zéro écriture)
    $preview = app(ReprisePreviewService::class)->previewCase($case, true);
    expect($preview['blocking_count'])->toBe(0)
        ->and(Booking::count())->toBe(0);

    $app = app(RepriseApplicationService::class);
    $app->validateItem($item, $accountant);
    $applied = $app->applyItem($item->fresh(), $accountant);

    // Rejeu idempotent ne crée rien de plus
    $app->applyItem($applied, $accountant);

    $booking = Booking::where('booking_number', 'STAY-MIG-120K')->firstOrFail();
    expect(Booking::where('booking_number', 'STAY-MIG-120K')->count())->toBe(1)
        ->and($booking->status)->toBe(BookingStatus::CHECKED_IN)
        ->and($booking->total_amount)->toBe(12_000_000)
        ->and($booking->paid_amount)->toBe(4_000_000)
        ->and($booking->balance_due)->toBe(8_000_000)
        ->and($room->fresh()->status)->toBe(RoomStatus::OCCUPIED)
        ->and($session->fresh()->theoreticalBalance())->toBe(0); // la caisse du jour n'est PAS gonflée
});

test('migration P1 : stock initial daté, bon de commande partiellement livré et à-nouveaux de bascule en cours d\'exercice', function () {
    $accountant = utilisateurAvecRole('accountant');
    $econome = utilisateurAvecRole('econome');

    $cat = StockCategory::create(['name' => 'Alimentaire', 'slug' => 'alimentaire']);
    $stockItem = StockItem::create([
        'stock_category_id' => $cat->id,
        'name' => 'Riz Parfumé 25kg',
        'reference' => 'RIZ-25KG',
        'unit' => 'sac',
        'current_stock' => 0,
        'min_stock' => 2,
        'average_cost' => 0,
    ]);

    $supplier = Supplier::create(['name' => 'Brasserie Test', 'code' => 'SUP-TEST']);

    // Exercice & période ouverts pour les à-nouveaux
    $fy = FiscalYear::create([
        'label' => (string) now()->year,
        'starts_on' => now()->startOfYear()->toDateString(),
        'ends_on' => now()->endOfYear()->toDateString(),
    ]);
    FiscalPeriod::create([
        'fiscal_year_id' => $fy->id,
        'starts_on' => now()->startOfMonth()->toDateString(),
        'ends_on' => now()->endOfMonth()->toDateString(),
    ]);

    $case = app(RepriseCaseService::class)->createCase([
        'title' => 'Bascule stocks, achats & compta',
        'type' => RecoveryCase::TYPE_MIGRATION,
        'source_system' => 'sage_bascule',
        'cutover_at' => now()->startOfMonth(),
    ], $accountant);

    $imports = app(RepriseImportService::class);
    $app = app(RepriseApplicationService::class);

    // 1. Stock initial
    $stockOpening = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_OPENING_STOCK,
        'external_reference' => 'STK-OPEN-01',
        'business_date' => now()->startOfMonth()->toDateString(),
        'real_occurred_at' => now()->startOfMonth()->toDateTimeString(),
        'amount_fcfa' => 145000,
        'payload' => ['stock_item_ref_or_name' => 'RIZ-25KG', 'quantity' => 10, 'unit_cost_fcfa' => 14500],
    ], $econome);
    $app->validateItem($stockOpening, $econome);
    $app->applyItem($stockOpening->fresh(), $econome);

    expect((float) $stockItem->fresh()->current_stock)->toBe(10.0)
        ->and($stockItem->fresh()->average_cost)->toBe(1_450_000);

    // 2. Bon de commande partiel (50 commandés, 30 déjà livrés -> reliquat 20)
    $poItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_PARTIAL_PO,
        'external_reference' => 'BC-MIG-07',
        'business_date' => now()->subDays(3)->toDateString(),
        'amount_fcfa' => 60000,
        'payload' => [
            'supplier_ref_or_name' => 'SUP-TEST',
            'stock_item_ref_or_name' => 'RIZ-25KG',
            'quantity_ordered' => 50,
            'quantity_received' => 30,
            'unit_price_fcfa' => 3000,
        ],
    ], $accountant);
    $app->validateItem($poItem, $accountant);
    $app->applyItem($poItem->fresh(), $accountant);

    $po = PurchaseOrder::where('number', 'BC-MIG-07')->firstOrFail();
    expect($po->status)->toBe(PurchaseOrder::STATUS_PARTIALLY_RECEIVED)
        ->and($po->lines()->first()->outstanding())->toBe(20.0);

    // 3. Dette fournisseur à payer
    $debtItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_SUPPLIER_DEBT,
        'external_reference' => 'FFR-MIG-09',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 150000,
        'payload' => [
            'supplier_ref_or_name' => 'SUP-TEST',
            'charge_account' => '601000',
            'label' => 'Solde fournisseur à payer',
            'amount_ttc_fcfa' => 150000,
            'post_to_ledger' => '0',
        ],
    ], $accountant);
    $app->validateItem($debtItem, $accountant);
    $app->applyItem($debtItem->fresh(), $accountant);
    expect(SupplierInvoice::where('number', 'FFR-MIG-09')->exists())->toBeTrue();

    // 4. À-nouveaux de bascule en cours d'exercice avec auxiliaire fournisseur
    $cutoverItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_CUTOVER_BALANCE,
        'external_reference' => 'ANOV-BASC-01',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 500000,
        'payload' => [
            'label' => 'À-nouveaux de bascule',
            'lines' => [
                ['account_code' => '521000', 'debit' => 50_000_000, 'credit' => 0, 'label' => 'Banque à la bascule'],
                ['account_code' => '401000', 'debit' => 0, 'credit' => 15_000_000, 'auxiliary_type' => Supplier::class, 'auxiliary_id' => $supplier->id, 'label' => 'Dette fournisseur'],
                ['account_code' => '110000', 'debit' => 0, 'credit' => 35_000_000, 'label' => 'Contrepartie report'],
            ],
        ],
    ], $accountant);
    $app->validateItem($cutoverItem, $accountant);
    $app->applyItem($cutoverItem->fresh(), $accountant);

    $entry = JournalEntry::where('reference', 'ANOV-BASC-01')->firstOrFail();
    expect($entry->lines()->sum('debit'))->toBe(50_000_000)
        ->and($entry->lines()->sum('credit'))->toBe(50_000_000);
});

// ─── INDISPONIBILITÉ P1 : PANNE, JOURNÉES CLÔTURÉES, CAISSE & MÉNAGE ────────

test('panne P1 : ticket restaurant sur journée clôturée régularisé à date ouverte, vente boutique décrémentée et tâche ménage respectant la chambre occupée', function () {
    $accountant = utilisateurAvecRole('accountant');
    $hkLeader = utilisateurAvecRole('housekeeping_leader');
    $room = Room::where('number', '101')->firstOrFail();
    $room->update(['status' => RoomStatus::OCCUPIED]); // déjà réoccupée depuis la panne !

    PointOfSale::create(['name' => 'Le Patio', 'slug' => 'le-patio', 'kind' => PointOfSale::KIND_RESTAURATION, 'code' => 'PATIO', 'is_active' => true]);

    $fy = FiscalYear::create([
        'label' => (string) now()->year,
        'starts_on' => now()->startOfYear()->toDateString(),
        'ends_on' => now()->endOfYear()->toDateString(),
    ]);
    FiscalPeriod::create([
        'fiscal_year_id' => $fy->id,
        'starts_on' => now()->startOfMonth()->toDateString(),
        'ends_on' => now()->endOfMonth()->toDateString(),
    ]);

    $closedDate = now()->subDay();
    NightAudit::create([
        'audit_date' => $closedDate->toDateString(),
        'closed_at' => now()->subDay()->endOfDay(),
        'closed_by' => $accountant->id,
    ]);

    $shopCat = ShopCategory::create(['name' => 'Artisanat', 'slug' => 'artisanat']);
    $shopProd = ShopProduct::create([
        'shop_category_id' => $shopCat->id,
        'name' => 'Masque Bamoun',
        'sku' => 'ART-01',
        'price' => 500_000, // 5 000 FCFA
        'stock_quantity' => 8,
        'reorder_level' => 2,
        'is_active' => true,
    ]);

    $case = app(RepriseCaseService::class)->createCase([
        'title' => 'Panne électrique lundi soir',
        'type' => RecoveryCase::TYPE_OUTAGE,
        'source_system' => 'carnets_lundi',
    ], $accountant);

    $imports = app(RepriseImportService::class);
    $app = app(RepriseApplicationService::class);

    // 1. Ticket restaurant 18 000 FCFA d'hier (NightAudit clôturé) -> régularisation à date ouverte + valueDate = hier
    $restoItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_RESTAURANT_TICKET,
        'external_reference' => 'TKT-PAN-042',
        'business_date' => $closedDate->toDateString(),
        'real_occurred_at' => $closedDate->copy()->setTime(21, 15)->toDateTimeString(),
        'amount_fcfa' => 18000,
        'cash_handling' => RecoveryItem::CASH_CLOSED_REGULARIZATION,
        'paper_author_name' => 'Caissier Lundi',
        'payload' => ['table_number' => 'T04', 'items_summary' => '2x Ndolé', 'payment_status' => 'paid', 'payment_method' => 'cash'],
    ], $accountant);
    $app->validateItem($restoItem, $accountant);
    $appliedResto = $app->applyItem($restoItem->fresh(), $accountant);

    $order = RestaurantCustomerOrder::findOrFail($appliedResto->target_model_id);
    expect($order->cash_register_session_id)->toBeNull();
    $regEntry = JournalEntry::where('reference', 'TKT-PAN-042')->firstOrFail();
    expect($regEntry->entry_date->toDateString())->toBe(now()->toDateString())
        ->and($regEntry->value_date->toDateString())->toBe($closedDate->toDateString());
    // NightAudit figé intact !
    expect(NightAudit::whereDate('audit_date', $closedDate->toDateString())->first()->revenue_total)->toBe(0);

    // 2. Vente boutique 2x Masque -> décrémente stock de 8 à 6
    $shopItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_SHOP_SALE,
        'external_reference' => 'VTE-PAN-07',
        'business_date' => now()->toDateString(),
        'amount_fcfa' => 10000,
        'cash_handling' => RecoveryItem::CASH_ALREADY_IN_DRAWER,
        'payload' => ['product_sku_or_name' => 'ART-01', 'quantity' => 2, 'unit_price_fcfa' => 5000, 'payment_status' => 'paid', 'payment_method' => 'cash'],
    ], $accountant);
    $app->validateItem($shopItem, $accountant);
    $app->applyItem($shopItem->fresh(), $accountant);
    expect($shopProd->fresh()->stock_quantity)->toBe(6)
        ->and(ShopOrder::where('order_number', 'VTE-PAN-07')->exists())->toBeTrue();

    // 3. Tâche housekeeping datée -> écrit Assignment + Log historique, mais NE touche PAS à la chambre actuellement OCCUPIED !
    $hkItem = $imports->buildManualItem($case, [
        'document_type' => RecoveryItem::DOC_HOUSEKEEPING_TASK,
        'external_reference' => 'HK-PAN-11',
        'business_date' => $closedDate->toDateString(),
        'real_occurred_at' => $closedDate->copy()->setTime(13, 30)->toDateTimeString(),
        'payload' => ['room_number' => '101', 'kind' => 'depart', 'action' => 'cleaned'],
    ], $hkLeader);
    $app->validateItem($hkItem, $hkLeader);
    $app->applyItem($hkItem->fresh(), $hkLeader);

    expect(HousekeepingAssignment::count())->toBe(1)
        ->and(HousekeepingLog::where('action', HousekeepingLog::CLEANED)->exists())->toBeTrue()
        ->and($room->fresh()->status)->toBe(RoomStatus::OCCUPIED);
});

// ─── ARCHIVE P2 : CONSULTABLE LECTURE SEULE SANS IMPACT SUR LES SOLDES ────────

test('archive P2 : classement avec scan privé et recherche, sans aucun impact sur paiements, écritures ou séjours', function () {
    $manager = utilisateurAvecRole('manager');

    $scan = UploadedFile::fake()->create('ancienne_facture.pdf', 80, 'application/pdf');
    $res = $this->actingAs($manager)->post(route('reprise.archive.store'), [
        'document_type' => 'facture_close',
        'source_origin' => 'ancien_pms_2025',
        'document_date' => '2025-10-15',
        'external_number' => 'OLD-FAC-2025-99',
        'third_party_name' => 'Client Historique SA',
        'total_fcfa' => 320000,
        'summary' => 'Archive séminaire 2025 soldé avant bascule',
        'file' => $scan,
    ]);
    $res->assertRedirect();

    $archive = RecoveryArchive::where('external_number', 'OLD-FAC-2025-99')->firstOrFail();

    // Aucun impact sur les tables vivantes
    expect(Payment::count())->toBe(0)
        ->and(Booking::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);

    // Recherche et téléchargement privé OK
    $this->actingAs($manager)
        ->get(route('reprise.archive.index', ['q' => 'Historique']))
        ->assertOk()
        ->assertSee('OLD-FAC-2025-99');

    $dl = $this->actingAs($manager)->get(route('reprise.archive.attachment', $archive));
    $dl->assertOk();
    expect($dl->headers->get('Cache-Control'))->toContain('no-store');
});

test('correspondances : affichage OK avec plan comptable et intervention reprise administrateur', function () {
    Account::firstOrCreate(
        ['code' => '521000'],
        [
            'label' => 'Banque locale',
            'account_class' => 5,
            'is_collective' => false,
            'is_postable' => true,
            'is_active' => true,
        ]
    );

    $admin = utilisateurAvecRole('admin', 'Admin IT');

    // Sans intervention : consultation OK avec bandeau explicatif, écriture refusée
    $this->actingAs($admin)
        ->get(route('reprise.dossiers.index'))
        ->assertOk()
        ->assertSee('Mode consultation (Administrateur)')
        ->assertDontSee('Ouvrir un dossier');

    $this->actingAs($admin)
        ->get(route('reprise.mappings.index'))
        ->assertOk()
        ->assertSee('Correspondances')
        ->assertSee('Mode consultation (Administrateur)');

    $this->actingAs($admin)
        ->postJson(route('reprise.dossiers.store'), [
            'title' => 'Refus sans intervention',
            'type' => RecoveryCase::TYPE_MIGRATION,
        ])
        ->assertForbidden();

    // Avec intervention déclarée « Reprise des données » : création et correspondances autorisées,
    // mais l'application financière reste strictement réservée à la comptabilité / finance.
    Intervention::create([
        'user_id' => $admin->id,
        'motif' => 'Bascule initiale établissement',
        'perimetres' => ['reprise'],
        'debut' => now(),
        'fin_prevue' => now()->addHour(),
    ]);
    $this->app->forgetInstance(PermissionResolver::class);

    $this->actingAs($admin)
        ->get(route('reprise.dossiers.index'))
        ->assertOk()
        ->assertSee('Ouvrir un dossier');

    $this->actingAs($admin)
        ->post(route('reprise.dossiers.store'), [
            'title' => 'Migration Euresto',
            'type' => RecoveryCase::TYPE_MIGRATION,
            'source_system' => 'euresto',
        ])
        ->assertRedirect();

    $dossier = RecoveryCase::where('title', 'Migration Euresto')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('reprise.mappings.store'), [
            'source_origin' => 'euresto',
            'mapping_type' => 'account',
            'external_key' => '521',
            'internal_id' => '521000',
            'internal_label' => 'Banque locale',
        ])
        ->assertRedirect();

    expect(RecoveryMapping::where('external_key', '521')->exists())->toBeTrue()
        ->and(app(PermissionResolver::class)->allows($admin->fresh(), 'reprise.pieces.appliquer_financier'))->toBeFalse();
});
