<?php

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

if (!function_exists('makeReplenishmentEconomeUser')) {
    function makeReplenishmentEconomeUser(string $name = 'Jean-Paul Kamga'): User
    {
        $u = User::factory()->create([
            'name' => $name,
            'role' => 'econome',
        ]);
        test()->actingAs($u);
        return $u;
    }
}

if (!function_exists('makeReplenishmentMembre')) {
    /** Un membre du circuit d'achat, connecté. */
    function makeReplenishmentMembre(string $role, string $name = 'Jean-Paul Kamga'): User
    {
        \App\Support\RoleCatalog::sync();
        $u = User::factory()->create(['name' => $name, 'is_active' => true]);
        $u->roles()->sync(Role::where('slug', $role)->pluck('id'));
        test()->actingAs($u = $u->fresh());

        return $u;
    }
}

test('un fournisseur prealablement cree dans les parametres fournit plusieurs produits avec prix et unites connus', function () {
    $econome = makeReplenishmentEconomeUser();

    // 1. Création du fournisseur dans les paramètres
    $fournisseur = Supplier::create([
        'name'           => 'Brasseries & Boissons du Cameroun',
        'code'           => 'FOURN-BRASS-01',
        'contact_person' => 'M. Talla Roger',
        'email'          => 'commandes@brasseries-cam.cm',
        'phone'          => '+237 699 00 11 22',
        'address'        => 'Zone Industrielle Bassa, Douala',
        'is_active'      => true,
    ]);

    $catBoissons = StockCategory::create(['name' => 'Boissons & Rafraîchissements']);

    // 2. Produits délivrés par ce fournisseur avec unité et prix connus
    $bierre1 = StockItem::create([
        'name'              => 'Casier Castel Beer 65cl (12 btles)',
        'code'              => 'BOIS-CAS-001',
        'unit'              => 'casier',
        'current_stock'     => 15,
        'min_stock'         => 5,
        'average_cost'      => 750000, // 7 500 F
        'supplier_id'       => $fournisseur->id,
        'stock_category_id' => $catBoissons->id,
        'is_active'         => true,
    ]);

    $jus1 = StockItem::create([
        'name'              => 'Carton Top Ananas 1L (6 btles)',
        'code'              => 'BOIS-TOP-002',
        'unit'              => 'carton',
        'current_stock'     => 8,
        'min_stock'         => 3,
        'average_cost'      => 450000, // 4 500 F
        'supplier_id'       => $fournisseur->id,
        'stock_category_id' => $catBoissons->id,
        'is_active'         => true,
    ]);

    // Un autre produit d'un autre fournisseur
    $autreFournisseur = Supplier::create([
        'name'      => 'Papeterie Centrale',
        'code'      => 'FOURN-PAP-02',
        'is_active' => true,
    ]);
    $papier = StockItem::create([
        'name'         => 'Rame Papier A4',
        'unit'         => 'rame',
        'current_stock' => 20,
        'supplier_id'  => $autreFournisseur->id,
        'is_active'    => true,
    ]);

    // Vérification de la relation fournisseur -> produits
    $produitsFournisseur = StockItem::where('supplier_id', $fournisseur->id)->get();
    expect($produitsFournisseur)->toHaveCount(2)
        ->and($produitsFournisseur->pluck('id'))->toContain($bierre1->id, $jus1->id)
        ->and($produitsFournisseur->pluck('id'))->not->toContain($papier->id);

    $url = route('economat.orders.create', ['supplier_id' => $fournisseur->id]);
    test()->actingAs($econome)->get($url)->assertRedirect()->assertSessionHas('access_denied_popup', true);

    makeReplenishmentMembre('purchasing_manager');
    test()->get($url)->assertOk()->assertViewHas('selectedSupplierId', $fournisseur->id);
});

test('un bon de commande est lie a strictement un seul fournisseur avec signature automatique Qwigley', function () {
    $econome = makeReplenishmentEconomeUser();

    $fournisseur = Supplier::create([
        'name'      => 'Société Alimentaire Camerounaise',
        'code'      => 'FOURN-SAC-03',
        'email'     => 'vente@sac-distrib.cm',
        'is_active' => true,
    ]);

    $item1 = StockItem::create([
        'name'          => 'Huile de Palme Raffinée 20L',
        'unit'          => 'bidon',
        'current_stock' => 4,
        'min_stock'     => 10,
        'average_cost'  => 1600000, // 16 000 F
        'supplier_id'   => $fournisseur->id,
        'is_active'     => true,
    ]);

    $item2 = StockItem::create([
        'name'          => 'Sac de Sel Raffiné 25kg',
        'unit'          => 'sac',
        'current_stock' => 2,
        'min_stock'     => 5,
        'average_cost'  => 650000, // 6 500 F
        'supplier_id'   => $fournisseur->id,
        'is_active'     => true,
    ]);

    // La demande de l'économat, approuvée par le contrôle de gestion…
    $demande = app(\App\Services\PurchaseRequestService::class)->create([
        'department' => 'economat',
        'lines'      => [
            ['stock_item_id' => $item1->id, 'quantity_requested' => 5, 'estimated_unit_price' => 16000],
            ['stock_item_id' => $item2->id, 'quantity_requested' => 4, 'estimated_unit_price' => 6500],
        ],
    ], $econome);
    app(\App\Services\PurchaseRequestService::class)->approve($demande, makeReplenishmentMembre('controller', 'Claire Ngo'));

    // … dont le responsable des achats tire le bon.
    makeReplenishmentMembre('purchasing_manager', 'Adrien Bertrand Meka');
    // Il choisit le fournisseur de chaque article.
    $response = test()->post(route('economat.purchase_requests.convert', $demande), [
        'line_suppliers' => $demande->lines->mapWithKeys(fn ($l) => [$l->id => $fournisseur->id])->all(),
    ]);
    $response->assertRedirect();

    $order = PurchaseOrder::where('supplier_id', $fournisseur->id)->latest()->first();
    expect($order)->not->toBeNull()
        ->and($order->supplier_id)->toBe($fournisseur->id)
        ->and($order->number)->toStartWith('BC-' . date('Y') . '-')
        ->and($order->status)->toBe('draft')
        ->and($order->lines)->toHaveCount(2)
        // Vérification de la signature automatique extraite du profil utilisateur (un des noms de l'utilisateur)
        ->and($order->issuer_signature)->toBe('Adrien')
        ->and($order->issuerSignature())->toBe('Adrien')
        // Total calculé : (5 * 16 000) + (4 * 6 500) = 80 000 + 26 000 = 106 000 F = 10 600 000 centimes
        ->and($order->total_amount)->toBe(10600000);
});

test('seul le responsable des achats peut saisir un bon direct', function () {
    $econome = makeReplenishmentEconomeUser();

    $item = StockItem::create([
        'name'          => 'Papier toilette pro',
        'unit'          => 'paquet',
        'current_stock' => 10,
        'is_active'     => true,
    ]);

    $fournisseur = Supplier::create(['name' => 'Hygiène Pro', 'is_active' => true]);
    $saisie = [
        'supplier_id' => $fournisseur->id,
        'lines' => [
            ['stock_item_id' => $item->id, 'quantity' => 10, 'unit_price' => 500],
        ],
    ];

    test()->post(route('economat.orders.store'), $saisie)->assertSessionHas('access_denied_popup', true);
    expect(PurchaseOrder::count())->toBe(0);

    $acheteur = makeReplenishmentMembre('purchasing_manager');
    test()->post(route('economat.orders.store'), $saisie)->assertSessionHas('success');

    $bon = PurchaseOrder::sole();
    expect($bon->created_by)->toBe($acheteur->id)
        ->and($bon->supplier_id)->toBe($fournisseur->id)
        ->and($bon->status)->toBe(PurchaseOrder::STATUS_DRAFT)
        ->and($bon->total_amount)->toBe(500_000)
        ->and(PurchaseRequest::count())->toBe(0);
});

test('les bons de commandes sont filtrables par fournisseur statut date et recherche avec KPI clairs', function () {
    $econome = makeReplenishmentEconomeUser();

    $f1 = Supplier::create(['name' => 'Boulangerie Moderne', 'code' => 'FOURN-BOUL-01', 'is_active' => true]);
    $f2 = Supplier::create(['name' => 'Grossiste Boissons SARL', 'code' => 'FOURN-BOIS-02', 'is_active' => true]);

    $item1 = StockItem::create(['name' => 'Farine de Blé 50kg', 'unit' => 'sac', 'current_stock' => 5, 'supplier_id' => $f1->id]);
    $item2 = StockItem::create(['name' => 'Eau Minérale 1.5L', 'unit' => 'pack', 'current_stock' => 10, 'supplier_id' => $f2->id]);

    // Bon 1 : Fournisseur 1, il y a 3 jours, statut 'draft'
    $bc1 = PurchaseOrder::create([
        'number'       => 'BC-2026-TEST01',
        'supplier_id'  => $f1->id,
        'created_by'   => $econome->id,
        'status'       => 'draft',
        'total_amount' => 5000000, // 50 000 F
    ]);
    $bc1->created_at = now()->subDays(3);
    $bc1->save();
    PurchaseOrderLine::create([
        'purchase_order_id' => $bc1->id,
        'stock_item_id'     => $item1->id,
        'quantity_ordered'  => 2,
        'unit_price'        => 2500000,
    ]);

    // Bon 2 : Fournisseur 2, aujourd'hui, statut 'sent'
    $bc2 = PurchaseOrder::create([
        'number'       => 'BC-2026-TEST02',
        'supplier_id'  => $f2->id,
        'created_by'   => $econome->id,
        'status'       => 'sent',
        'total_amount' => 8000000, // 80 000 F
    ]);
    $bc2->created_at = now();
    $bc2->save();
    PurchaseOrderLine::create([
        'purchase_order_id' => $bc2->id,
        'stock_item_id'     => $item2->id,
        'quantity_ordered'  => 4,
        'unit_price'        => 2000000,
    ]);

    // 1. Consultation globale : les 2 bons sont visibles
    makeReplenishmentMembre('purchasing_manager');
    $resGlobal = test()->get(route('economat.orders.index'));
    $resGlobal->assertOk();
    $resGlobal->assertSee('Bons de commande fournisseurs');
    $resGlobal->assertSee('BC-2026-TEST01');
    $resGlobal->assertSee('BC-2026-TEST02');
    $resGlobal->assertSee('Boulangerie Moderne');
    $resGlobal->assertSee('Grossiste Boissons SARL');

    // 2. Filtrage par Fournisseur : Fournisseur 1 uniquement
    $resF1 = test()->get(route('economat.orders.index', ['supplier_id' => $f1->id]));
    $resF1->assertOk();
    $resF1->assertSee('BC-2026-TEST01');
    $resF1->assertDontSee('BC-2026-TEST02');

    // 3. Filtrage par Statut : 'sent'
    $resStatut = test()->get(route('economat.orders.index', ['statut' => 'sent']));
    $resStatut->assertOk();
    $resStatut->assertSee('BC-2026-TEST02');
    $resStatut->assertDontSee('BC-2026-TEST01');

    // 4. Filtrage par Période : aujourd'hui seulement
    $resDate = test()->get(route('economat.orders.index', [
        'du' => now()->toDateString(),
        'au' => now()->toDateString(),
    ]));
    $resDate->assertOk();
    $resDate->assertSee('BC-2026-TEST02');
    $resDate->assertDontSee('BC-2026-TEST01');

    // 5. Filtrage par Recherche textuelle (numéro ou nom)
    $resSearch = test()->get(route('economat.orders.index', ['recherche' => 'TEST01']));
    $resSearch->assertOk();
    $resSearch->assertSee('BC-2026-TEST01');
    $resSearch->assertDontSee('BC-2026-TEST02');
});

test('le service achats peut imprimer ou exporter la liste des bons de commande sous forme de tableau selon une periode definie', function () {
    $acheteur = makeReplenishmentMembre('purchasing_manager');

    $f = Supplier::create(['name' => 'Fournisseur Fruits Frais', 'is_active' => true]);
    $item = StockItem::create(['name' => 'Ananas Victoria', 'unit' => 'kg', 'supplier_id' => $f->id]);

    $bc = PurchaseOrder::create([
        'number'       => 'BC-2026-EXP01',
        'supplier_id'  => $f->id,
        'created_by'   => $acheteur->id,
        'status'       => 'draft',
        'total_amount' => 12500000, // 125 000 F
    ]);
    PurchaseOrderLine::create([
        'purchase_order_id' => $bc->id,
        'stock_item_id'     => $item->id,
        'quantity_ordered'  => 50,
        'unit_price'        => 250000,
    ]);

    // Export en vue d'impression (format = impression)
    $resPrintList = test()->get(route('economat.orders.export', [
        'format' => 'impression',
        'du'     => now()->subDays(7)->toDateString(),
        'au'     => now()->toDateString(),
    ]));

    $resPrintList->assertOk();
    $resPrintList->assertSee('BC-2026-EXP01');
    $resPrintList->assertSee('Fournisseur Fruits Frais');
    $resPrintList->assertSee('125 000');
});

test('un bon individuel peut etre consulte en detail et imprime au format officiel avec police Qwigley et signature', function () {
    $acheteur = makeReplenishmentMembre('purchasing_manager', 'Rodrigue Tchouassi');

    $fournisseur = Supplier::create([
        'name'           => 'Société Industrielle des Viandes',
        'code'           => 'FOURN-VIANDE-09',
        'contact_person' => 'Mme. Essomba Christine',
        'email'          => 'contact@siv-viandes.cm',
        'phone'          => '+237 677 88 99 00',
        'address'        => 'Abattoir Municipal, Yaoundé',
        'is_active'      => true,
    ]);

    $boeuf = StockItem::create([
        'name'          => 'Filet de Bœuf Local 1er Choix',
        'code'          => 'BOUCH-BOEUF-01',
        'unit'          => 'kg',
        'current_stock' => 10,
        'min_stock'     => 15,
        'average_cost'  => 400000, // 4 000 F / kg
        'supplier_id'   => $fournisseur->id,
        'is_active'     => true,
    ]);

    $order = PurchaseOrder::create([
        'number'           => 'BC-2026-OF001',
        'supplier_id'      => $fournisseur->id,
        'created_by'       => $acheteur->id,
        'issuer_signature' => 'Rodrigue Tchouassi',
        'status'           => 'draft',
        'total_amount'     => 8000000, // 80 000 F
    ]);

    PurchaseOrderLine::create([
        'purchase_order_id' => $order->id,
        'stock_item_id'     => $boeuf->id,
        'quantity_ordered'  => 20,
        'unit_price'        => 400000,
    ]);

    // 1. Consultation de la vue détail
    $resShow = test()->get(route('economat.orders.show', $order));
    $resShow->assertOk();
    $resShow->assertSee('BC-2026-OF001');
    $resShow->assertSee('Société Industrielle des Viandes');
    $resShow->assertSee('Bon mono-fournisseur');
    $resShow->assertSee('Signature Émetteur');
    $resShow->assertSee('Rodrigue Tchouassi');
    $resShow->assertSee('Qwigley');
    $resShow->assertSee('Filet de Bœuf Local 1er Choix');
    $resShow->assertSee('80 000');

    // 2. Impression officielle du bon de commande (format PDF / impression directe)
    // La version sans prix, celle qui part chez le fournisseur.
    $resPrint = test()->get(route('economat.orders.print', [$order, 'prix' => 0]));
    $resPrint->assertOk();
    $resPrint->assertSee('Bon de Commande Fournisseur');
    $resPrint->assertSee('BC-2026-OF001');
    $resPrint->assertSee('Société Industrielle des Viandes');
    $resPrint->assertSee('Rodrigue Tchouassi');
    $resPrint->assertSee('Qwigley');
    $resPrint->assertSee('Le Responsable des Achats', false);
    // Le bon imprimé part chez le fournisseur : aucun prix.
    $resPrint->assertDontSee('80 000');
});

test('la réception rapide sur le bon refuse un formulaire vide, et fait entrer ce qui est saisi', function () {
    $econome = makeReplenishmentEconomeUser();
    $fournisseur = Supplier::create(['name' => 'SOCOICAM SARL', 'is_active' => true]);
    $tuyau = StockItem::create(['name' => 'Tuyau PVC Ø200', 'unit' => 'barre', 'current_stock' => 0, 'is_active' => true]);
    $bon = PurchaseOrder::create(['supplier_id' => $fournisseur->id, 'status' => PurchaseOrder::STATUS_SENT]);
    $ligne = PurchaseOrderLine::create(['purchase_order_id' => $bon->id, 'stock_item_id' => $tuyau->id, 'quantity_ordered' => 7, 'unit_price' => 4700000]);

    // La carte Articles présente le récapitulatif sans saisie directe de réception.
    makeReplenishmentMembre('purchasing_manager');
    test()->get(route('economat.orders.show', $bon))->assertOk()
        ->assertDontSee('Reçu maintenant')
        ->assertDontSee('Valider la réception');

    // L'économe réceptionne. Rien de saisi : ce n'est pas une réception.
    test()->actingAs($econome)->post(route('economat.orders.receive', $bon), ['received' => [$ligne->id => '']])
        ->assertSessionHas('error', 'Aucune quantité reçue : saisissez les quantités réellement livrées.');
    expect($bon->fresh()->status)->toBe(PurchaseOrder::STATUS_SENT)
        ->and((float) $tuyau->fresh()->current_stock)->toBe(0.0);

    test()->post(route('economat.orders.receive', $bon), ['received' => [$ligne->id => '7']])->assertSessionHas('success');
    expect($bon->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED)
        ->and((float) $tuyau->fresh()->current_stock)->toBe(7.0);
});

test('les boutons du catalogue fournisseur sur nouveau bon de commande embarquent leurs icônes SVG et libellés', function () {
    \App\Support\RoleCatalog::sync();
    $acheteur = makeReplenishmentMembre('purchasing_manager', 'Gaston Ewa');
    $fournisseur = Supplier::create(['name' => 'Boucherie Moderne Akwa', 'is_active' => true]);
    $item = StockItem::create([
        'name'          => 'Filet de boeuf',
        'unit'          => 'kg',
        'current_stock' => 5,
        'average_cost'  => 400000,
        'supplier_id'   => $fournisseur->id,
        'is_active'     => true,
    ]);
    app(\App\Services\SupplierTariffService::class)->fixer($item, $fournisseur->id, 400000);

    $html = test()->actingAs($acheteur)
        ->get(route('economat.orders.create', ['supplier_id' => $fournisseur->id]))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Articles au catalogue de')
        ->toContain('aria-label="Comparer les prix d\'autres fournisseurs pour cet article"')
        ->toContain('aria-label="Ajouter à la commande"')
        ->toContain('<path d="M5 12h14"/><path d="M12 5v14"/>')
        ->toContain('<path d="M13 6h3a2 2 0 0 1 2 2v7"/><path d="M11 18H8a2 2 0 0 1-2-2V9"/>')
        ->toContain('refreshIcons()')
        ->toContain('Filet de boeuf');
});

test("le modèle d'impression du bon de commande affiche les 4 signataires (Achats, Contrôle, RAF et DG)", function () {
    \App\Support\RoleCatalog::sync();
    $acheteur = makeReplenishmentMembre('purchasing_manager', 'Gaston Ewane');
    $fournisseur = Supplier::create(['name' => 'Boucherie Moderne Akwa', 'is_active' => true]);
    $item = StockItem::create([
        'name'          => 'Lardons fumés',
        'unit'          => 'kg',
        'current_stock' => 2,
        'average_cost'  => 600000,
        'supplier_id'   => $fournisseur->id,
        'is_active'     => true,
    ]);
    $bon = PurchaseOrder::create([
        'supplier_id'      => $fournisseur->id,
        'created_by'       => $acheteur->id,
        'issuer_signature' => 'Gaston',
        'status'           => PurchaseOrder::STATUS_DRAFT,
    ]);
    PurchaseOrderLine::create([
        'purchase_order_id' => $bon->id,
        'stock_item_id'     => $item->id,
        'quantity_ordered'  => 2,
        'unit_price'        => 600000,
    ]);
    $bon->recalculateTotal();

    foreach ([0, 1] as $prix) {
        $response = test()->actingAs($acheteur)
            ->get(route('economat.orders.print', [$bon, 'prix' => $prix]))
            ->assertOk()
            ->assertSee('Le Responsable des Achats', false)
            ->assertSee('Contrôle de gestion', false)
            ->assertSee('Le Responsable Administratif et Financier (RAF)', false)
            ->assertSee('Le Directeur Général (DG)', false);

        if ($prix === 0) {
            $response->assertDontSee('12 000');
        } else {
            $response->assertSee('12 000');
        }
    }
});
