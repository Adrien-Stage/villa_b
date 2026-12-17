<?php

namespace App\Http\Controllers\Economat;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Notifications\PurchaseOrderUpdated;
use App\Services\DocumentExporter;
use App\Services\Notifier;
use App\Services\ProcurementApprovalWorkflow;
use App\Services\PurchaseOrderService;
use App\Support\Document\Colonne;
use App\Support\Document\Document;
use App\Support\PrixFournisseurs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    use \App\Http\Controllers\Concerns\PaginatesLists;

    private const MAX_EXPORT = 2000;

    /** Direction et comptabilité suivent l'engagement puis la dette fournisseur. */
    private const WATCHERS = ['manager', 'accountant'];

    /** Le bon parti, l'économat attend la livraison. */
    private const A_L_ENVOI = [...self::WATCHERS, 'econome'];

    /** La marchandise arrivée, le responsable des achats sait sa commande servie. */
    private const A_LA_RECEPTION = [...self::WATCHERS, 'purchasing_manager'];

    public function __construct(
        private Notifier $notifier,
        private ProcurementApprovalWorkflow $approvalWorkflow
    ) {
    }

    public function index(Request $request): View
    {
        $orders = $this->filtrer($request)->paginate(self::PAR_PAGE)->withQueryString();

        $statsQuery = PurchaseOrder::query();
        if ($supplierId = $request->query('fournisseur') ?: $request->query('supplier_id')) {
            $statsQuery->where('supplier_id', $supplierId);
        }
        if ($debut = $this->date($request->query('du'))) {
            $statsQuery->whereDate('created_at', '>=', $debut);
        }
        if ($fin = $this->date($request->query('au'))) {
            $statsQuery->whereDate('created_at', '<=', $fin);
        }

        $stats = [
            'total'        => (clone $statsQuery)->count(),
            'draft'        => (clone $statsQuery)->where('status', PurchaseOrder::STATUS_DRAFT)->count(),
            'sent'         => (clone $statsQuery)->where('status', PurchaseOrder::STATUS_SENT)->count(),
            'received'     => (clone $statsQuery)->whereIn('status', [PurchaseOrder::STATUS_RECEIVED,
                PurchaseOrder::STATUS_PARTIALLY_RECEIVED])->count(),
            'total_amount' => (int) (clone $statsQuery)->where('status', '!=', PurchaseOrder::STATUS_CANCELLED)
                ->sum('total_amount'),
        ];

        $suppliers = Supplier::active()->orderBy('name')->get();

        return view('economat.orders.index', [
            'orders'    => $orders,
            'suppliers' => $suppliers,
            'stats'     => $stats,
            'filtres'   => $this->filtresAppliques($request),
        ]);
    }

    public function approve(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $approvedOrder = $this->approvalWorkflow->approve($order, Auth::user(), $validated['notes'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($approvedOrder->approval_step) {
            $this->notifier->toRoles([$approvedOrder->approval_step], new PurchaseOrderUpdated($approvedOrder),
                Auth::id());
        } else {
            $this->notifier->toRoles(['purchasing_manager'], new PurchaseOrderUpdated($approvedOrder), Auth::id());
        }

        return back()->with('success', $approvedOrder->approval_step
            ? "Validation du bon {$order->number} enregistrée. Il passe à l’étape "
                . (ProcurementApprovalWorkflow::ORDER_STEPS[$approvedOrder->approval_step]
                    ?? $approvedOrder->approval_step) . '.'
            : "Bon {$order->number} validé par le DG ; il revient au responsable des achats pour son envoi.");
    }

    public function notes(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_notes' => ['required', 'array'],
            'supplier_notes.*' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
                if (! $lockedOrder->canBeSent() || $lockedOrder->isRegularisation()) {
                    throw new \RuntimeException(
                        'Les remarques fournisseur ne peuvent être modifiées qu’après validation du bon et avant sa transmission.'
                    );
                }

                $lines = $lockedOrder->lines()->lockForUpdate()->get()->keyBy('id');
                foreach ($validated['supplier_notes'] as $lineId => $note) {
                    $line = $lines->get((int) $lineId);
                    if (! $line) {
                        throw new \RuntimeException('Une remarque ne correspond pas à un article de ce bon de commande.');
                    }

                    $line->update(['supplier_note' => $note]);
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('success', 'Les remarques destinées au fournisseur ont été enregistrées.');
    }

    /**
     * Export et impression structurée de la liste des bons de commande selon une période/filtre.
     */
    public function export(Request $request, DocumentExporter $exporteur)
    {
        $format = (string) $request->query('format', DocumentExporter::FORMAT_IMPRESSION);

        abort_unless(DocumentExporter::formatValide($format), 404);

        $lignes = $this->filtrer($request)->limit(self::MAX_EXPORT)->get();

        AuditLog::record(Auth::id(), 'export', 'Export des bons de commande fournisseur (' . $format . ') — '
            . $lignes->count() . ' ligne(s)', 'economat', ['format' => $format, 'filtres' => $request->query()]);

        $document = Document::intitule('Bons de commande fournisseurs')
            ->sousTitre('Commandes de réapprovisionnement et engagements auprès des fournisseurs')
            ->filtres($this->filtresAppliques($request))
            ->colonnes([
                Colonne::texte('number', 'N° Bon'),
                Colonne::dateHeure('created_at', 'Date émission'),
                Colonne::texte('supplier.name', 'Fournisseur'),
                Colonne::texte('supplier.phone', 'Téléphone'),
                Colonne::nombre('lines_count', 'Articles'),
                Colonne::montant('total_amount', 'Montant TTC'),
                Colonne::texte('status_label', 'Statut'),
                Colonne::texte('issuer_signature', 'Signataire'),
            ])
            ->lignes($lignes)
            ->note($lignes->count() >= self::MAX_EXPORT
                ? 'Export limité aux ' . self::MAX_EXPORT
                    . ' commandes les plus récentes. Affinez les filtres pour le reste.'
                : null);

        return $exporteur->rendre($document, $format);
    }

    /**
     * Requête filtrée partagée par la liste et par l'export.
     */
    private function filtrer(Request $request): Builder
    {
        $query = PurchaseOrder::with(['supplier', 'createdBy', 'lines.item.category'])
            ->withCount('lines')
            ->latest();

        if ($supplierId = $request->query('fournisseur') ?: $request->query('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }

        if ($statut = $request->query('statut') ?: $request->query('status')) {
            if (array_key_exists($statut, PurchaseOrder::STATUSES)) {
                $query->where('status', $statut);
            }
        }

        if ($debut = $this->date($request->query('du'))) {
            $query->whereDate('created_at', '>=', $debut);
        }

        if ($fin = $this->date($request->query('au'))) {
            $query->whereDate('created_at', '<=', $fin);
        }

        if ($recherche = trim((string) $request->query('recherche'))) {
            $query->where(function ($q) use ($recherche) {
                $q->where('number', 'like', '%' . $recherche . '%')
                    ->orWhere('notes', 'like', '%' . $recherche . '%')
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', '%' . $recherche . '%')
                        ->orWhere('code', 'like', '%' . $recherche . '%'));
            });
        }

        return $query;
    }

    private function filtresAppliques(Request $request): array
    {
        $supplierName = null;
        if ($sId = $request->query('fournisseur') ?: $request->query('supplier_id')) {
            $supplierName = Supplier::find($sId)?->name;
        }

        return array_filter([
            'Fournisseur' => $supplierName,
            'Statut'      => PurchaseOrder::STATUSES[$request->query('statut') ?: $request->query('status')] ?? null,
            'Du'          => $this->date($request->query('du'))?->format('d/m/Y'),
            'Au'          => $this->date($request->query('au'))?->format('d/m/Y'),
            'Recherche'   => trim((string) $request->query('recherche')) ?: null,
        ]);
    }

    private function date(?string $valeur): ?Carbon
    {
        if (!$valeur) {
            return null;
        }

        try {
            return Carbon::parse($valeur);
        } catch (\Throwable) {
            return null;
        }
    }

    public function create(Request $request): View
    {
        $suppliers = Supplier::active()->orderBy('name')->withCount('stockItems')->get();
        $items     = StockItem::active()->with(['category', 'supplier', 'suppliers'])->orderBy('name')->get();
        $selectedSupplierId = (int) ($request->query('supplier_id') ?: $request->query('fournisseur') ?: 0);
        $selectedItemId     = (int) ($request->query('item_id') ?: $request->query('article') ?: 0);

        return view('economat.orders.create', compact('suppliers', 'items', 'selectedSupplierId', 'selectedItemId'));
    }

    /**
     * Fournisseurs d'un article, ordonnés par prix (dernière livraison ou tarif catalogue),
     * pour alimenter le comparateur lors de l'émission d'un bon de commande.
     */
    public function fournisseurs(Request $request, StockItem $item): JsonResponse
    {
        $periode = $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
        ]);

        $du = ! empty($periode['du']) ? Carbon::parse($periode['du']) : null;
        $au = ! empty($periode['au']) ? Carbon::parse($periode['au']) : ($du ? now() : null);

        return response()->json([
            'article' => [
                'id'            => $item->id,
                'nom'           => $item->name,
                'reference'     => $item->reference,
                'unite'         => $item->shortUnit(),
                'stock_actuel'  => (float) $item->current_stock,
                'category_name' => $item->category?->name ?? 'Général',
            ],
            'periode' => $du ? ['du' => $du->toDateString(), 'au' => $au->toDateString()] : null,
            'fournisseurs' => PrixFournisseurs::comparer($item, $du, $au),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id'           => ['required_without:lines.*.supplier_id', 'nullable', 'exists:suppliers,id'],
            'expected_at'           => ['nullable', 'date'],
            'notes'                 => ['nullable', 'string', 'max:1000'],
            'lines'                 => ['required', 'array', 'min:1'],
            'lines.*.stock_item_id' => ['required', 'exists:stock_items,id'],
            'lines.*.supplier_id'   => ['nullable', 'exists:suppliers,id'],
            'lines.*.quantity'      => ['required', 'numeric', 'min:0.001'],
            'lines.*.unit_price'    => ['required', 'numeric', 'min:0'],   // en FCFA
        ], [
            'lines.required'               => 'Sélectionnez au moins un article pour ce bon de commande.',
            'supplier_id.required'         => 'Veuillez sélectionner un fournisseur.',
            'supplier_id.required_without' => 'Veuillez sélectionner un fournisseur.',
        ]);

        $globalSupplierId = $validated['supplier_id'] ?? null;
        foreach ($validated['lines'] as $line) {
            $ligneSupId = $line['supplier_id'] ?? $globalSupplierId;
            if (empty($ligneSupId)) {
                return back()->withInput()->with('error', 'Chaque article doit être rattaché à un fournisseur.');
            }
        }

        $createdOrders = DB::transaction(function () use ($validated, $globalSupplierId) {
            $user = Auth::user();
            $signature = $user ? $user->signatureName() : null;
            $tenantId = Auth::user()?->tenant_id
                ?? \App\Models\Tenant::current()?->id;

            $linesBySupplier = collect($validated['lines'])->groupBy(function ($line) use ($globalSupplierId) {
                return (int) ($line['supplier_id'] ?? $globalSupplierId);
            });

            $orders = collect();

            foreach ($linesBySupplier as $supplierId => $lines) {
                $order = PurchaseOrder::create([
                    'supplier_id'      => $supplierId,
                    'expected_at'      => $validated['expected_at'] ?? null,
                    'notes'            => $validated['notes'] ?? null,
                    'created_by'       => Auth::id(),
                    'issuer_signature' => $signature,
                    'tenant_id'        => $tenantId,
                    'approval_status'  => PurchaseOrder::APPROVAL_IN_PROGRESS,
                    'approval_step'    => 'purchasing_manager',
                    'approval_round'   => 1,
                ]);
                $this->approvalWorkflow->initializeOrder($order, $user);

                foreach ($lines as $line) {
                    $unitPriceCentimes = (int) round((float) $line['unit_price'] * 100);

                    PurchaseOrderLine::create([
                        'purchase_order_id' => $order->id,
                        'stock_item_id'     => $line['stock_item_id'],
                        'quantity_ordered'  => $line['quantity'],
                        'unit_price'        => $unitPriceCentimes,
                    ]);

                    $item = StockItem::find($line['stock_item_id']);
                    if ($item && empty($item->supplier_id)) {
                        app(\App\Services\SupplierTariffService::class)->fixer($item, (int) $supplierId,
                            $unitPriceCentimes);
                    }
                }

                $order->recalculateTotal();
                $orders->push($order);
            }

            return $orders;
        });

        foreach ($createdOrders as $order) {
            if ($order->approval_step) {
                $this->notifier->toRoles([$order->approval_step], new PurchaseOrderUpdated($order), Auth::id());
            }
        }

        if ($createdOrders->count() === 1) {
            $order = $createdOrders->first();

            return redirect()
                ->route('economat.orders.show', $order)
                ->with('success', "Bon de commande {$order->number} créé et signé numériquement.");
        }

        $numeros = $createdOrders->pluck('number')->implode(', ');

        return redirect()
            ->route('economat.orders.index')
            ->with('success', "{$createdOrders->count()} bons de commande créés et signés : {$numeros}.");
    }

    public function show(PurchaseOrder $order): View
    {
        $order->load(['supplier', 'lines.item.category', 'lines.item.packagings', 'createdBy', 'receivedBy',
            'purchaseRequest', 'receipts.receivedBy', 'receipts.attachments', 'receipts.lines.item', 'invoices',
            'approvals.approver']);

        return view('economat.orders.show', [
            'order' => $order,
            'approvalSteps' => ProcurementApprovalWorkflow::ORDER_STEPS,
            'canApprove' => $this->approvalWorkflow->canApprove($order, Auth::user()),
        ]);
    }

    /**
     * Bon de commande officiel fournisseur imprimable :
     * - Version chiffrée (avec prix unitaire et total) pour le suivi financier et l'engagement.
     * - Version non chiffrée (sans prix) pour le bon de commande envoyé au fournisseur.
     */
    public function print(Request $request, PurchaseOrder $order): View
    {
        $order->load(['supplier', 'lines.item.category', 'createdBy', 'purchaseRequest.reviewedBy',
            'approvals.approver']);

        $avecPrix = true;
        if ($request->has('prix')) {
            $avecPrix = $request->boolean('prix');
        } elseif ($request->boolean('sans_prix') || $request->query('version') === 'sans_prix') {
            $avecPrix = false;
        }

        return view('economat.orders.print', [
            'order'    => $order,
            'avecPrix' => $avecPrix,
            'tenant'   => \App\Models\Tenant::first(),
            'approvalSteps' => ProcurementApprovalWorkflow::ORDER_STEPS,
        ]);
    }

    /** Envoi du bon par email au fournisseur. */
    public function send(PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        try {
            $sent = $service->send($order);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Le bon est marqué envoyé même si l'email échoue : l'engagement de
        // dépense existe, la direction doit le savoir dans les deux cas.
        $this->notifier->toRoles(self::A_L_ENVOI, new PurchaseOrderUpdated($order->fresh('supplier')), auth()->id());

        return $sent
            ? back()->with('success', "Bon {$order->number} envoyé à {$order->supplier->email}.")
            : back()->with('error', "Le bon est marqué comme envoyé, mais l'email n'a pas pu partir. Vérifiez l'adresse et réessayez.");
    }

    /**
     * Le bon est parvenu au fournisseur sans email (main propre, téléphone,
     * WhatsApp) : il passe à « envoyé » et pourra être réceptionné.
     */
    public function transmit(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'moyen' => ['required', Rule::in(array_keys(PurchaseOrder::TRANSMISSIONS_MANUELLES))],
        ], [
            'moyen.required' => 'Indiquez comment le bon est parvenu au fournisseur.',
        ]);

        try {
            $service->markTransmitted($order, $validated['moyen']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->notifier->toRoles(self::A_L_ENVOI, new PurchaseOrderUpdated($order->fresh('supplier')), auth()->id());

        return back()->with('success', "Bon {$order->number} transmis au fournisseur ("
            . mb_strtolower(PurchaseOrder::TRANSMISSIONS_MANUELLES[$validated['moyen']])
            . ') : sa livraison peut maintenant être réceptionnée.');
    }

    /** Réception (totale ou partielle) : entrée en stock des quantités livrées. */
    public function receive(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'received'             => ['required', 'array'],
            'received.*'           => ['nullable', 'numeric', 'min:0'],
            'received_packaging'   => ['nullable', 'array'],
            'received_packaging.*' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $service->receive($order, array_map('floatval', $validated['received']), $validated['received_packaging']
                ?? []);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        // La marchandise est entrée en stock : la facture fournisseur suit.
        $this->notifier->toRoles(self::A_LA_RECEPTION, new PurchaseOrderUpdated($order->fresh('supplier')),
            auth()->id());

        return back()->with('success', "Réception enregistrée pour le bon {$order->number}.");
    }

    public function cancel(PurchaseOrder $order): RedirectResponse
    {
        if (!$order->canBeCancelled()) {
            return back()->with('error', 'Ce bon ne peut plus être annulé.');
        }

        $order->update([
            'status' => PurchaseOrder::STATUS_CANCELLED,
            'approval_status' => PurchaseOrder::APPROVAL_CANCELLED,
            'approval_step' => null,
        ]);
        // Le dernier bon en attente annulé, la demande sort du circuit.
        $order->purchaseRequest?->archiverSiCommandee();
        // Plus de livraison attendue : le bon de réception en attente est annulé.
        app(\App\Services\GoodsReceiptService::class)->ouvrirAttente($order);

        return back()->with('success', "Bon {$order->number} annulé.");
    }
}
