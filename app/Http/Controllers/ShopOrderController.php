<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\FolioItem;
use App\Models\PointOfSale;
use App\Models\ShopOrder;
use App\Models\ShopOrderItem;
use App\Models\ShopProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ShopProductLowStock;
use App\Services\CashRegisterCircuit;
use App\Services\CheckOutService;
use App\Services\Notifier;
use App\Services\PosInvoiceNumberService;
use App\Services\TaxationService;
use App\Support\CashClosurePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShopOrderController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'payment_status' => 'nullable|in:paid,unpaid,refunded',
            'payment_method' => 'nullable|in:cash,mtn_momo,orange_money,mobile_money,card,room_charge,other',
            'date_from' => 'nullable|date',
            'date_to' => array_filter([
                'nullable',
                'date',
                $request->filled('date_from') ? 'after_or_equal:date_from' : null,
            ]),
            'created_by' => 'nullable|integer|min:1',
        ]);

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query = ShopOrder::query()
            ->with(['items.product', 'customer', 'booking.room', 'createdBy']);

        // Filtre recherche (numéro, client, téléphone ou article vendu)
        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('order_number', $likeOp, "%{$search}%")
                    ->orWhere('customer_name', $likeOp, "%{$search}%")
                    ->orWhere('customer_phone', $likeOp, "%{$search}%")
                    ->orWhereHas('items.product', fn ($pq) => $pq
                        ->where('name', $likeOp, "%{$search}%")
                        ->orWhere('sku', $likeOp, "%{$search}%"));
            });
        }

        if (! empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }

        if (! empty($filters['payment_method'])) {
            $query->where('payment_method', $filters['payment_method']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (! empty($filters['created_by'])) {
            $query->where('created_by', (int) $filters['created_by']);
        }

        $statsQuery = clone $query;
        $stats = [
            'count' => (clone $statsQuery)->count(),
            'paid_total' => (int) (clone $statsQuery)->where('payment_status', 'paid')->sum('total_amount'),
            'all_total' => (int) (clone $statsQuery)->sum('total_amount'),
        ];

        $orders = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $cashiers = User::query()
            ->whereIn('id', ShopOrder::query()->select('created_by')->distinct())
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('shop.orders.index', [
            'orders' => $orders,
            'stats' => $stats,
            'cashiers' => $cashiers,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        $activeSession = $this->resolveOpenShopSession(
            'Vous devez ouvrir votre caisse avant de pouvoir enregistrer une vente.'
        );
        if ($activeSession instanceof RedirectResponse) {
            return $activeSession;
        }

        $products = ShopProduct::query()
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->with('category')
            ->orderBy('name')
            ->get();

        $customers = Customer::query()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $bookings = Booking::query()
            ->where('status', BookingStatus::CHECKED_IN)
            ->with(['customer', 'room'])
            ->orderByDesc('id')
            ->get();

        return view('shop.orders.create', [
            'products' => $products,
            'customers' => $customers,
            'bookings' => $bookings,
            'activeSession' => $activeSession,
        ]);
    }

    public function store(Request $request)
    {
        $tenant = Tenant::current();

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'customer_first_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'customer_id' => 'nullable|exists:customers,id',
            'create_customer' => 'nullable|boolean',
            'booking_id' => 'nullable|exists:bookings,id',
            'payment_method' => 'required|in:cash,mtn_momo,orange_money,card,room_charge,other',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:shop_products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
            'encaisser' => 'nullable|boolean',
            'amount_received_fcfa' => 'nullable|numeric|min:0',
        ], [
            'payment_method.required' => 'Choisissez la méthode de règlement.',
            'payment_method.in' => 'Cette méthode de règlement n\'existe pas.',
            'items.required' => 'Ajoutez au moins un article à la commande.',
            'items.min' => 'Ajoutez au moins un article à la commande.',
            'items.*.product_id.required' => 'Choisissez un article sur chaque ligne.',
            'items.*.quantity.required' => 'Indiquez la quantité de chaque article.',
            'items.*.quantity.min' => 'La quantité de chaque article doit être d\'au moins 1.',
        ]);

        // Si room_charge, le booking_id est obligatoire
        if ($validated['payment_method'] === 'room_charge' && empty($validated['booking_id'])) {
            return back()->withInput()->withErrors(['booking_id' => 'Vous devez sélectionner une chambre pour débiter sur le séjour.']);
        }

        // Si on associe à un booking, récupérer le client du booking
        $booking = null;
        if (! empty($validated['booking_id'])) {
            $booking = Booking::where('id', $validated['booking_id'])
                ->where('status', BookingStatus::CHECKED_IN)
                ->with('customer')
                ->first();

            if (! $booking) {
                return back()->withInput()->withErrors(['booking_id' => 'Le séjour sélectionné n\'est pas en cours.']);
            }

            // Auto-remplir les infos client depuis le booking
            $validated['customer_id'] = $booking->customer_id;
            $validated['customer_name'] = $booking->customer->last_name ?? 'Client';
        }

        // Créer un nouveau client si demandé
        if (! empty($validated['create_customer']) && empty($validated['customer_id'])) {
            $customer = Customer::create([
                'first_name' => $validated['customer_first_name'] ?? 'Inconnu',
                'last_name' => $validated['customer_name'] ?? 'Inconnu',
                'phone' => $validated['customer_phone'] ?? null,
            ]);
            $validated['customer_id'] = $customer->id;
            $validated['customer_name'] = $customer->full_name ?? ($customer->first_name.' '.$customer->last_name);
        }

        // customer_name requis : fallback si vide
        if (empty($validated['customer_name'])) {
            $validated['customer_name'] = 'Client de passage';
        }

        // Vérifier que tous les produits existent
        $productIds = array_values(array_unique(collect($validated['items'])->pluck('product_id')->map(fn ($id) => (int) $id)->all()));
        $products = ShopProduct::query()
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            return back()->withErrors('Un ou plusieurs produits sont invalides');
        }

        // Vérifier les quantités cumulées par article avant transaction
        $requestedQuantities = [];
        foreach ($validated['items'] as $item) {
            $pid = (int) $item['product_id'];
            $requestedQuantities[$pid] = ($requestedQuantities[$pid] ?? 0) + (int) $item['quantity'];
        }
        foreach ($requestedQuantities as $pid => $qty) {
            $product = $products->get($pid);
            if ($product->stock_quantity < $qty) {
                return back()->withInput()->withErrors([
                    'items' => "Stock insuffisant pour {$product->name}",
                ]);
            }
        }

        $activeSession = $this->resolveOpenShopSession('Vous devez ouvrir votre caisse.');
        if ($activeSession instanceof RedirectResponse) {
            return $activeSession;
        }

        // Produits passés sous leur seuil de réassort par cette vente ; rempli
        // dans la transaction, notifié une fois la commande réellement acquise.
        $lowStock = [];
        $encaisser = ! empty($validated['encaisser']);
        $receivedCents = isset($validated['amount_received_fcfa']) && $validated['amount_received_fcfa'] !== ''
            ? (int) round(((float) $validated['amount_received_fcfa']) * 100)
            : null;

        if ($encaisser && $validated['payment_method'] === 'cash' && $receivedCents !== null) {
            $expectedTotal = 0;
            foreach ($requestedQuantities as $pid => $qty) {
                $expectedTotal += ($products->get($pid)->price * $qty);
            }
            if ($receivedCents < $expectedTotal) {
                return back()->withInput()->withErrors([
                    'amount_received_fcfa' => 'Le montant perçu est insuffisant pour encaisser cette vente.',
                ]);
            }
        }

        // Créer la vente dans une transaction avec verrouillage pessimiste du stock
        try {
            $order = DB::transaction(function () use ($validated, $productIds, $activeSession, $booking, $encaisser, &$lowStock) {
                $lockedProducts = ShopProduct::query()
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $grouped = [];
                foreach ($validated['items'] as $item) {
                    $pid = (int) $item['product_id'];
                    $grouped[$pid] = ($grouped[$pid] ?? 0) + (int) $item['quantity'];
                }

                foreach ($grouped as $pid => $qty) {
                    $product = $lockedProducts->get($pid);
                    if (! $product || $product->stock_quantity < $qty) {
                        throw new \RuntimeException('Stock insuffisant pour '.($product?->name ?? 'l’article sélectionné').'.');
                    }
                }

                $shopPos = $activeSession->pointOfSale
                    ?? PointOfSale::query()->ofKind(PointOfSale::KIND_BOUTIQUE)->orderBy('sort_order')->first();
                $orderNumber = app(PosInvoiceNumberService::class)->forShop($shopPos);
                $totalItems = 0;
                $subtotal = 0;

                $order = ShopOrder::create([
                    'point_of_sale_id' => $shopPos?->id,
                    'order_number' => $orderNumber,
                    'customer_name' => $validated['customer_name'],
                    'customer_phone' => $validated['customer_phone'] ?? null,
                    'customer_id' => $validated['customer_id'] ?? null,
                    'booking_id' => $validated['booking_id'] ?? null,
                    'payment_method' => $validated['payment_method'],
                    'created_by' => auth()->id(),
                    'cash_register_session_id' => $activeSession->id,
                    'notes' => $validated['notes'] ?? null,
                    'payment_status' => 'unpaid',
                ]);

                // Créer les items et mettre à jour les stocks verrouillés
                foreach ($grouped as $pid => $qty) {
                    $product = $lockedProducts->get($pid);
                    $itemTotal = $product->price * $qty;
                    $totalItems += $qty;
                    $subtotal += $itemTotal;

                    ShopOrderItem::create([
                        'shop_order_id' => $order->id,
                        'shop_product_id' => $product->id,
                        'quantity' => $qty,
                        'unit_price' => $product->price,
                        'item_total' => $itemTotal,
                    ]);

                    $wasAboveThreshold = $product->stock_quantity > $product->reorder_level;
                    $product->decrement('stock_quantity', $qty);

                    if ($wasAboveThreshold && $product->stock_quantity <= $product->reorder_level) {
                        $lowStock[] = $product;
                    }
                }

                // Les prix boutique sont des TTC : la TVA est extraite du total,
                // jamais ajoutée par dessus — le client paie le même montant.
                $totalAmount = $subtotal;
                $taxAmount = app(TaxationService::class)->breakdown($totalAmount)->vat;

                $order->update([
                    'total_items' => $totalItems,
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'total_amount' => $totalAmount,
                ]);

                // Si room_charge → créer la ligne folio et marquer payé immédiatement
                if ($validated['payment_method'] === 'room_charge' && $booking) {
                    $folio = FolioItem::create([
                        'booking_id' => $booking->id,
                        'customer_id' => $booking->customer_id,
                        'type' => FolioItem::TYPE_SHOP,
                        'description' => "Boutique — Commande #{$order->order_number}",
                        'quantity' => 1,
                        'unit_price' => (int) $totalAmount,
                        'total_price' => (int) $totalAmount,
                        'is_complimentary' => false,
                        'earns_points' => true,
                        'recorded_by' => Auth::id(),
                        'occurred_at' => now(),
                        'notes' => $order->notes,
                    ]);

                    $order->update([
                        'folio_item_id' => $folio->id,
                        'payment_status' => 'paid',
                        'paid_at' => now(),
                    ]);

                    app(CheckOutService::class)->recalculateTotals($booking->fresh());
                } elseif ($encaisser) {
                    $order->update([
                        'payment_status' => 'paid',
                        'paid_at' => now(),
                    ]);

                    AuditLog::record(
                        Auth::id(),
                        'sensitive_action',
                        'Encaissement immédiat de '.number_format($totalAmount / 100, 0, ',', ' ')." FCFA pour la vente boutique #{$order->order_number}",
                        'shop',
                        ['order_id' => $order->id, 'order_number' => $order->order_number, 'amount' => $totalAmount]
                    );
                }

                return $order;
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        foreach ($lowStock as $product) {
            $this->notifier->toRoles(['shop_manager', 'manager'], new ShopProductLowStock($product));
        }

        if ($encaisser) {
            $changeCents = ($validated['payment_method'] === 'cash' && $receivedCents !== null)
                ? max(0, $receivedCents - $order->total_amount)
                : 0;

            return redirect()->route('shop.orders.create')
                ->with('success', "Vente #{$order->order_number} encaissée (".number_format($order->total_amount / 100, 0, ',', ' ').' FCFA).')
                ->with('last_order_id', $order->id)
                ->with('last_order_number', $order->order_number)
                ->with('last_change_cents', $changeCents);
        }

        return redirect()->route('shop.orders.show', $order)
            ->with('success', 'Commande créée avec succès');
    }

    public function show(ShopOrder $order): View
    {
        $order->load(['items.product', 'customer', 'booking.customer', 'booking.room', 'createdBy']);

        return view('shop.orders.show', [
            'order' => $order,
        ]);
    }

    public function markAsPaid(ShopOrder $order, Request $request)
    {
        if ($order->payment_status === 'paid') {
            return back()->with('info', 'Commande déjà payée');
        }

        $activeSession = $this->resolveOpenShopSession(
            'Veuillez ouvrir votre caisse pour encaisser.',
            redirectBack: true
        );
        if ($activeSession instanceof RedirectResponse) {
            return $activeSession;
        }

        $order->update([
            'payment_status' => 'paid',
            'paid_at' => now(),
            'cash_register_session_id' => $activeSession->id,
        ]);

        AuditLog::record(
            Auth::id(),
            'sensitive_action',
            'Paiement de '.number_format($order->total_amount / 100, 0, ',', ' ')." FCFA enregistré pour la commande boutique #{$order->order_number}",
            'shop',
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'amount' => $order->total_amount]
        );

        return back()->with('success', 'Paiement enregistré');
    }

    public function refund(ShopOrder $order)
    {

        if ($order->payment_status !== 'paid') {
            return back()->withErrors('Seules les commandes payées peuvent être remboursées');
        }

        // Une vente portée sur une chambre vit dans le folio du séjour : la
        // rembourser sans la retirer du folio laisserait le client la payer.
        $sejour = $order->folio_item_id ? $order->booking : null;
        if ($order->folio_item_id && $sejour && $sejour->status !== BookingStatus::CHECKED_IN) {
            return back()->withErrors("Le séjour n'est plus en cours : cette vente est déjà sur la facture du client, son remboursement se règle avec la réception.");
        }

        DB::transaction(function () use ($order, $sejour) {
            // Remboursement et restauration du stock
            foreach ($order->items as $item) {
                $item->product->increment('stock_quantity', $item->quantity);
            }

            $order->update([
                'payment_status' => 'refunded',
            ]);

            if ($order->folio_item_id && $sejour) {
                FolioItem::whereKey($order->folio_item_id)->delete();
                app(CheckOutService::class)->recalculateTotals($sejour->fresh());
            }
        });

        AuditLog::record(
            Auth::id(),
            'sensitive_action',
            "Remboursement de la commande boutique #{$order->order_number} (Montant: ".number_format($order->total_amount / 100, 0, ',', ' ').' FCFA)',
            'shop',
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'amount' => $order->total_amount]
        );

        return back()->with('success', 'Remboursement effectué et stock restauré');
    }

    public function receipt(ShopOrder $order): View
    {
        $order->load(['items.product', 'customer', 'booking.room', 'createdBy']);

        return view('shop.orders.receipt', [
            'order' => $order,
        ]);
    }

    private function resolveOpenShopSession(string $missingMessage, bool $redirectBack = false): CashRegisterSession|RedirectResponse
    {
        $circuit = app(CashRegisterCircuit::class);
        $user = auth()->user();

        if ($open = $circuit->ouverte($user, 'shop')) {
            return $open;
        }

        $pending = $circuit->enCours($user, 'shop');
        if ($pending && $pending->isPendingReview()) {
            $message = 'Votre dernier comptage attend le contrôle de '
                .CashClosurePolicy::witnessLabel()
                .' : vous ouvrirez une nouvelle caisse ensuite.';

            return $redirectBack
                ? back()->with('warning', $message)
                : redirect()->route('shop.orders.index')->with('warning', $message);
        }

        return $redirectBack
            ? back()->with('warning', $missingMessage)
            : redirect()->route('shop.cash_register.open')->with('warning', $missingMessage);
    }
}
