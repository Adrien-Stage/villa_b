<?php

use App\Models\ProcurementApproval;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementApprovalWorkflow;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function approbateurCircuitAchats(string $role, string $name): User
{
    $user = User::factory()->create(['name' => $name, 'role' => $role, 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', $role)->pluck('id'));

    return $user->fresh();
}

beforeEach(function () {
    RoleCatalog::sync();
    activerModules(['economat']);
});

test('la demande suit RA, contrôle, RAF et DG avec les observations et visas propres à chaque étape', function () {
    $econome = approbateurCircuitAchats('econome', 'Économe Demandeur');
    $ra = approbateurCircuitAchats('purchasing_manager', 'Responsable Achats');
    $controleur = approbateurCircuitAchats('controller', 'Contrôle Gestion');
    $raf = approbateurCircuitAchats('finance_manager', 'Responsable Financier');
    $dg = approbateurCircuitAchats('manager', 'Directeur Général');

    $article = StockItem::create([
        'name' => 'Riz', 'unit' => 'sac', 'current_stock' => 37.5, 'is_active' => true,
    ]);
    $request = app(PurchaseRequestService::class)->create([
        'lines' => [['stock_item_id' => $article->id, 'quantity_requested' => 10]],
    ], $econome);
    $workflow = app(ProcurementApprovalWorkflow::class);

    expect($request->approval_status)->toBe(PurchaseRequest::APPROVAL_IN_PROGRESS)
        ->and($request->approval_step)->toBe('purchasing_manager')
        ->and($workflow->canApprove($request, $controleur))->toBeFalse();

    $this->actingAs($ra)->get(route('economat.purchase_requests.show', $request))
        ->assertOk()->assertSee('Valider cette étape')->assertSee('Responsable des Achats (RA)')
        ->assertSee('Stock restant')->assertSee('37,5');
    app(PurchaseRequestService::class)->approve($request, $ra, 'Quantité confirmée', [
        $request->lines->sole()->id => 8,
    ]);

    $request->refresh();
    expect($request->approval_step)->toBe('controller')
        ->and($request->status)->toBe(PurchaseRequest::STATUS_PENDING);

    $this->actingAs($controleur)->get(route('economat.purchase_requests.show', $request))
        ->assertOk()->assertSee('Quantité confirmée')->assertSee('Valider cette étape');
    app(PurchaseRequestService::class)->approve($request, $controleur, 'Budget vérifié');

    $request->refresh();
    expect($request->approval_step)->toBe('finance_manager');
    app(PurchaseRequestService::class)->approve($request, $raf, 'Financement accordé');

    $request->refresh();
    expect($request->approval_step)->toBe('manager');
    app(PurchaseRequestService::class)->approve($request, $dg, 'Bon pour validation');

    $request->refresh()->load('approvals.approver');
    expect($request->approval_status)->toBe(PurchaseRequest::APPROVAL_VALIDATED)
        ->and($request->status)->toBe(PurchaseRequest::STATUS_APPROVED)
        ->and($request->reviewed_by)->toBe($dg->id)
        ->and($request->approvals)->toHaveCount(4)
        ->and($request->approvalForStep('controller')->note)->toBe('Budget vérifié')
        ->and($request->approvalForStep('finance_manager')->signed_name)->toBe($raf->signatureName());

    $this->actingAs($ra)->get(route('economat.purchase_requests.print', $request))
        ->assertOk()
        ->assertSee('Responsable Achats')
        ->assertSee('Contrôle Gestion')
        ->assertSee('Responsable Financier')
        ->assertSee('Directeur Général')
        ->assertSee('Stock restant')
        ->assertSee('37,5')
        ->assertSee('Budget vérifié');
});

test('un bon de commande attend le RAF puis le DG avant tout envoi au fournisseur', function () {
    $econome = approbateurCircuitAchats('econome', 'Économe Demandeur');
    $ra = approbateurCircuitAchats('purchasing_manager', 'Responsable Achats');
    $controleur = approbateurCircuitAchats('controller', 'Contrôle Gestion');
    $raf = approbateurCircuitAchats('finance_manager', 'Responsable Financier');
    $dg = approbateurCircuitAchats('manager', 'Directeur Général');
    $supplier = Supplier::create(['name' => 'Fournisseur Test', 'is_active' => true]);
    $article = StockItem::create([
        'name' => 'Huile', 'unit' => 'bidon', 'supplier_id' => $supplier->id, 'is_active' => true,
    ]);

    $request = app(PurchaseRequestService::class)->create([
        'lines' => [['stock_item_id' => $article->id, 'quantity_requested' => 2]],
    ], $econome);
    $service = app(PurchaseRequestService::class);
    $service->approve($request, $ra);
    $service->approve($request, $controleur);
    $service->approve($request, $raf);
    $service->approve($request, $dg);
    $order = $service->convertToOrders($request->fresh(), $ra, null, [
        $request->lines->sole()->id => $supplier->id,
    ])->sole();

    expect($order->approval_status)->toBe(PurchaseOrder::APPROVAL_IN_PROGRESS)
        ->and($order->approval_step)->toBe('finance_manager')
        ->and($order->approvals()->where('step', 'purchasing_manager')->exists())->toBeTrue()
        ->and($order->canBeSent())->toBeFalse();

    expect(fn () => app(PurchaseOrderService::class)->markTransmitted($order, 'telephone'))
        ->toThrow(RuntimeException::class);

    $workflow = app(ProcurementApprovalWorkflow::class);
    $this->actingAs($raf)->get(route('economat.orders.show', $order))
        ->assertOk()->assertSee('Valider cette étape');
    $workflow->approve($order, $raf, 'Prix fournisseur contrôlé');
    expect($order->fresh()->approval_step)->toBe('manager');

    $workflow->approve($order, $dg, 'Bon pour commande');
    $order->refresh()->load('approvals.approver');
    expect($order->approval_status)->toBe(PurchaseOrder::APPROVAL_VALIDATED)
        ->and($order->canBeSent())->toBeTrue();

    $this->actingAs($ra)->get(route('economat.orders.print', [$order, 'prix' => 0]))
        ->assertOk()
        ->assertSee('Responsable Achats')
        ->assertSee('Responsable Financier')
        ->assertSee('Directeur Général')
        ->assertSee('Prix fournisseur contrôlé');

    app(PurchaseOrderService::class)->markTransmitted($order, 'telephone');
    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_SENT);
});

test('les validations automatiques RA des demandes et commandes émises par le RA sont tracées', function () {
    $ra = approbateurCircuitAchats('purchasing_manager', 'Responsable Achats');
    $article = StockItem::create(['name' => 'Papier', 'unit' => 'paquet', 'is_active' => true]);
    $request = app(PurchaseRequestService::class)->create([
        'lines' => [['stock_item_id' => $article->id, 'quantity_requested' => 1]],
    ], $ra);

    expect($request->approval_step)->toBe('controller')
        ->and($request->approvalForStep('purchasing_manager'))->toBeInstanceOf(ProcurementApproval::class)
        ->and($request->approvalForStep('purchasing_manager')->approver_id)->toBe($ra->id);
});
