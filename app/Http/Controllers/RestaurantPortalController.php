<?php

namespace App\Http\Controllers;

use App\Models\PointOfSale;
use App\Models\RestaurantCustomerOrder;
use App\Models\RestaurantCustomerOrderItem;
use App\Models\RestaurantMenuCategory;
use App\Models\RestaurantMenuItem;
use App\Models\Tenant;
use App\Services\PosInvoiceNumberService;
use App\Services\RestaurantAssignmentService;
use App\Services\RestaurantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RestaurantPortalController extends Controller
{
    public function __construct(private readonly RestaurantAssignmentService $assignment) {}

    public function menu(Request $request, Tenant $tenant): View
    {
        abort_unless($tenant->is_active, 404);

        $restaurant = $this->restaurant($request);

        $tableNumber = $request->query('table');
        $tableNumber = is_string($tableNumber) ? trim($tableNumber) : null;
        if ($tableNumber !== null && $tableNumber !== '' && Str::length($tableNumber) > 10) {
            $tableNumber = Str::substr($tableNumber, 0, 10);
        }

        $categories = RestaurantMenuCategory::query()
            ->withoutGlobalScopes()
            ->duRestaurant($restaurant)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $items = RestaurantMenuItem::query()
            ->withoutGlobalScopes()
            ->duRestaurant($restaurant)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('portal.restaurant.menu', [
            'tenant' => $tenant,
            'restaurant' => $restaurant,
            'plusieurs' => app(RestaurantContext::class)->plusieurs(),
            'tableNumber' => $tableNumber,
            'categories' => $categories,
            'items' => $items,
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($tenant->is_active, 404);

        $restaurant = $this->restaurant($request);

        $validated = $request->validate([
            'table_number' => ['required', 'string', 'max:10'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items_json' => ['required', 'string', 'max:20000'],
        ]);

        $raw = json_decode($validated['items_json'], true);
        if (! is_array($raw)) {
            return back()->withErrors(['items' => 'Panier invalide.'])->withInput();
        }

        $lines = [];
        foreach ($raw as $row) {
            $id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
            $qty = is_array($row) ? (int) ($row['qty'] ?? 0) : 0;

            if ($id <= 0 || $qty <= 0) {
                continue;
            }
            if ($qty > 99) {
                $qty = 99;
            }
            $lines[$id] = ($lines[$id] ?? 0) + $qty;
        }

        if (empty($lines)) {
            return back()->withErrors(['items' => 'Ajoute au moins un article avant de valider.'])->withInput();
        }

        $itemIds = array_keys($lines);
        // Le client commande sur la carte du restaurant où il est attablé.
        $menuItems = RestaurantMenuItem::query()
            ->withoutGlobalScopes()
            ->duRestaurant($restaurant)
            ->where('is_active', true)
            ->whereIn('id', $itemIds)
            ->get()
            ->keyBy('id');

        if ($menuItems->count() !== count($itemIds)) {
            return back()->withErrors(['items' => 'Certains articles ne sont plus disponibles. Recharge la page.'])->withInput();
        }

        $tableNumber = trim((string) $validated['table_number']);
        if ($tableNumber === '') {
            return back()->withErrors(['table_number' => 'Le numero de table est obligatoire.'])->withInput();
        }

        $customerName = $validated['customer_name'] !== null ? trim((string) $validated['customer_name']) : null;
        if ($customerName === '') {
            $customerName = null;
        }

        $customerPhone = $validated['customer_phone'] !== null ? trim((string) $validated['customer_phone']) : null;
        if ($customerPhone === '') {
            $customerPhone = null;
        }

        $notes = $validated['notes'] !== null ? trim((string) $validated['notes']) : null;
        if ($notes === '') {
            $notes = null;
        }

        $trackingToken = Str::random(40);
        $trackingTokenExpiresAt = now()->addHours(24);

        $order = DB::transaction(function () use ($restaurant, $tableNumber, $customerName, $customerPhone, $notes, $lines, $menuItems, $trackingToken, $trackingTokenExpiresAt) {
            if ($restaurant) {
                PointOfSale::query()->active()->lockForUpdate()->findOrFail($restaurant->id)->exiger(PointOfSale::SERVICE_SALLE);
            }

            $total = 0;

            foreach ($lines as $menuItemId => $qty) {
                $item = $menuItems->get($menuItemId);
                $total += (int) $item->price * (int) $qty;
            }

            $order = RestaurantCustomerOrder::query()
                ->withoutGlobalScopes()
                ->create([
                    'invoice_number' => app(PosInvoiceNumberService::class)->forRestaurant($restaurant),
                    'point_of_sale_id' => $restaurant?->id,
                    'source' => 'portal',
                    'created_by' => null,
                    'table_number' => $tableNumber,
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'status' => 'pending',
                    'total_amount' => $total,
                    'tracking_token' => $trackingToken,
                    'tracking_token_expires_at' => $trackingTokenExpiresAt,
                    'notes' => $notes,
                    'placed_at' => now(),
                ]);

            foreach ($lines as $menuItemId => $qty) {
                $item = $menuItems->get($menuItemId);
                $lineTotal = (int) $item->price * (int) $qty;

                RestaurantCustomerOrderItem::query()
                    ->withoutGlobalScopes()
                    ->create([
                        'restaurant_customer_order_id' => $order->id,
                        'menu_item_id' => $item->id,
                        'item_name' => $item->name,
                        'quantity' => $qty,
                        'unit_price' => (int) $item->price,
                        'total_price' => $lineTotal,
                        'special_requests' => null,
                    ]);
            }

            return $order;
        });

        // Sauvegarde de l'autorisation d'accès dans la session du visiteur
        $sessionTokens = (array) $request->session()->get('portal_orders', []);
        $sessionTokens[$order->id] = $trackingToken;
        $request->session()->put('portal_orders', $sessionTokens);

        // Le client a validé : la commande est aussitôt confiée à un serveur en
        // salle (répartition au moins chargé), à charge de lui de la transmettre en
        // cuisine puis d'apporter le plat à la table.
        $this->assignment->assignPortalOrder($order);

        return redirect()->route('portal.restaurant.order', [
            'tenant' => $tenant->slug,
            'order' => $order->id,
            'token' => $trackingToken,
        ]);
    }

    public function order(Request $request, Tenant $tenant, int $order): View
    {
        abort_unless($tenant->is_active, 404);

        $orderModel = RestaurantCustomerOrder::query()
            ->withoutGlobalScopes()
            ->with('items')
            ->findOrFail($order);

        // S5 : Les commandes internes (créées par le personnel) ne sont jamais exposées publiquement
        if ($orderModel->source !== 'portal') {
            abort(404);
        }

        // S5 : Contrôle d'accès : vérification par jeton aléatoire d'URL ou par session visiteur
        $queryToken = (string) $request->query('token');
        $sessionTokens = (array) $request->session()->get('portal_orders', []);
        $sessionToken = $sessionTokens[$orderModel->id] ?? null;

        $hasValidSession = $sessionToken && hash_equals((string) $orderModel->tracking_token, (string) $sessionToken);
        $hasValidToken = $queryToken !== '' && hash_equals((string) $orderModel->tracking_token, $queryToken);

        if (! $hasValidSession && ! $hasValidToken) {
            abort(403, 'Accès non autorisé à cette commande.');
        }

        // S5 : Expiration du jeton de suivi
        if ($orderModel->tracking_token_expires_at && now()->isAfter($orderModel->tracking_token_expires_at)) {
            abort(403, 'Le lien de suivi de cette commande a expiré.');
        }

        return view('portal.restaurant.order', [
            'tenant' => $tenant,
            'order' => $orderModel,
            'trackingToken' => $queryToken ?: $sessionToken,
        ]);
    }

    /**
     * Restaurant du QR code : chaque restaurant a le sien. Sans précision —
     * les QR codes imprimés avant qu'il y en ait plusieurs —, le premier.
     * On ne commande à table que dans un restaurant qui a une salle.
     */
    private function restaurant(Request $request): ?PointOfSale
    {
        $tous = app(RestaurantContext::class)->restaurants();
        $restaurants = $tous->filter(fn (PointOfSale $r): bool => $r->offre(PointOfSale::SERVICE_SALLE));
        $choix = $request->input('restaurant');

        if (is_string($choix) && $choix !== '') {
            return $restaurants->firstWhere('slug', $choix) ?? abort(404);
        }

        // Sans restaurant déclaré, la carte entière, comme avant ; sinon
        // jamais la carte de tous à la fois.
        return $restaurants->first() ?? ($tous->isEmpty() ? null : abort(404));
    }
}
