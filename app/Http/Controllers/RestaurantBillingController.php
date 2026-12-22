<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\FolioItem;
use App\Models\PointOfSale;
use App\Models\RestaurantCustomerOrder;
use App\Services\CashRegisterCircuit;
use App\Services\CheckOutService;
use App\Services\PosInvoiceNumberService;
use App\Services\RestaurantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestaurantBillingController extends Controller
{
    private const PAYMENT_METHODS = ['cash', 'mtn_momo', 'orange_money', 'card', 'room_charge', 'other'];

    public function index(Request $request, RestaurantContext $contexte): View
    {
        $query = RestaurantCustomerOrder::query()
            ->visiblesPour(Auth::user())
            ->withCount('items')
            ->orderByDesc('id');

        if ($request->filled('payment_status')) {
            $query->where('payment_status', (string) $request->input('payment_status'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('table')) {
            $table = trim((string) $request->input('table'));
            $query->where('table_number', 'ilike', "%{$table}%");
        }

        // Les clients logés qui ont consommé au restaurant : leurs commandes
        // sont rattachées à un séjour. C'est la liste que la caisse du
        // restaurant rapproche des folios, sans ouvrir le fichier clients de
        // l'hébergement.
        if ($request->boolean('residents') || $contexte->residentsSeulement(Auth::user())) {
            $query->whereNotNull('booking_id');
        }

        $orders = $query->with(['booking.room', 'booking.customer'])->paginate(15)->withQueryString();

        return view('restaurant.billing.index', [
            'orders' => $orders,
            'paymentMethods' => self::PAYMENT_METHODS,
            'caisse' => app(CashRegisterCircuit::class)->enCours(Auth::user(), 'restaurant')?->load('pointOfSale'),
            'residentsSeulement' => $contexte->residentsSeulement(Auth::user()),
        ]);
    }

    public function show(RestaurantCustomerOrder $order): View
    {
        $this->assertVisible($order);

        $order->load(['items', 'booking.room', 'booking.customer', 'booking.guests']);

        $checkedInBookings = Booking::query()
            ->where('status', BookingStatus::CHECKED_IN)
            ->with(['room', 'customer'])
            ->orderByDesc('id')
            ->take(50)
            ->get();

        return view('restaurant.billing.show', [
            'caisse' => app(CashRegisterCircuit::class)->ouverte(Auth::user(), 'restaurant'),
            'order' => $order,
            'paymentMethods' => self::PAYMENT_METHODS,
            'checkedInBookings' => $checkedInBookings,
        ]);
    }

    public function markPaid(Request $request, RestaurantCustomerOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(self::PAYMENT_METHODS)],
            'booking_id' => ['nullable', 'integer'],
        ]);

        $this->assertVisible($order);

        if ($order->payment_status === 'paid') {
            return back()->with('success', 'Commande deja payee.');
        }

        $method = (string) $validated['payment_method'];

        $refus = $method === 'room_charge'
            ? $this->porterAuFolio($order, (int) ($validated['booking_id'] ?? 0))
            : $this->encaisserEnCaisse($order, $method);

        if ($refus !== null) {
            return $refus;
        }

        AuditLog::record(
            Auth::id(),
            'sensitive_action',
            'Paiement de '.number_format($order->total_amount / 100, 0, ',', ' ')
                ." FCFA enregistré pour la commande restaurant #{$order->id} (Méthode: {$method})",
            'restaurant',
            ['order_id' => $order->id, 'amount' => $order->total_amount, 'method' => $method]
        );

        return redirect()
            ->route('restaurant.billing.show', $order)
            ->with('success', 'Paiement enregistre.');
    }

    private function encaisserEnCaisse(RestaurantCustomerOrder $order, string $method): ?RedirectResponse
    {
        // La session de caisse ouverte rattache l'encaissement à son comptage.
        $session = app(CashRegisterCircuit::class)->ouverte(Auth::user(), 'restaurant');

        if (! $session) {
            return back()->withErrors(['cash_register' => 'Ouvrez votre caisse avant d\'encaisser.']);
        }

        // Une note s'encaisse à la caisse de son restaurant.
        if ($order->point_of_sale_id && $session->point_of_sale_id && $order->point_of_sale_id !== $session
            ->point_of_sale_id) {
            return back()->withErrors(['cash_register' => 'Cette note appartient à un autre restaurant : elle s\'encaisse à la caisse de ce restaurant.']);
        }

        $posId = $order->point_of_sale_id ?? $session->point_of_sale_id;
        $posModel = $posId ? PointOfSale::find($posId) : null;

        $order->update([
            'invoice_number' => $order->invoice_number ?: app(PosInvoiceNumberService::class)->forRestaurant($posModel),
            'payment_status' => 'paid',
            'payment_method' => $method,
            'amount_paid' => (int) $order->total_amount,
            'paid_at' => now(),
            'paid_by' => Auth::id(),
            'cash_register_session_id' => $session->id,
            // La note se rattache au restaurant de la caisse qui l'encaisse.
            'point_of_sale_id' => $posId,
        ]);

        return null;
    }

    private function porterAuFolio(RestaurantCustomerOrder $order, int $bookingId): ?RedirectResponse
    {
        if ($bookingId <= 0) {
            return back()->withErrors(['booking_id' => 'Selectionne un resident (sejour en cours).']);
        }

        $booking = Booking::query()
            ->where('id', $bookingId)
            ->where('status', BookingStatus::CHECKED_IN)
            ->with('customer')
            ->first();

        if (! $booking) {
            return back()->withErrors(['booking_id' => 'Resident invalide (le sejour doit etre en cours).']);
        }

        DB::transaction(function () use ($order, $booking) {
            // Idempotence: ne pas recreer 2 fois la ligne folio.
            if (! $order->folio_item_id) {
                $folio = FolioItem::create([
                    'booking_id' => $booking->id,
                    'customer_id' => $booking->customer_id,
                    'type' => FolioItem::TYPE_RESTAURANT,
                    'description' => "Restaurant — Commande #{$order->id} (Table {$order->table_number})",
                    'quantity' => 1,
                    'unit_price' => (int) $order->total_amount,
                    'total_price' => (int) $order->total_amount,
                    'is_complimentary' => false,
                    'earns_points' => true,
                    'recorded_by' => Auth::id(),
                    'occurred_at' => now(),
                    'notes' => $order->notes,
                ]);

                $order->folio_item_id = $folio->id;
                $order->booking_id = $booking->id;
            }

            $order->payment_status = 'paid';
            $order->payment_method = 'room_charge';
            $order->amount_paid = (int) $order->total_amount;
            $order->paid_at = now();
            $order->paid_by = Auth::id();
            $order->save();
        });

        // Met a jour les totaux du booking pour reflet immediat (extras, total, solde)
        app(CheckOutService::class)->recalculateTotals($booking->fresh());

        return null;
    }

    public function markUnpaid(RestaurantCustomerOrder $order): RedirectResponse
    {
        $this->assertVisible($order);

        // Annuler un encaissement modifie le contenu théorique de la caisse
        // qui l'a reçu : seulement dans sa propre caisse, et tant qu'elle n'est
        // pas comptée. Après, c'est un écart à expliquer, pas une ligne à effacer.
        if ($order->cash_register_session_id) {
            $caisse = CashRegisterSession::find($order->cash_register_session_id);

            if ($caisse && ($caisse->user_id !== Auth::id() || $caisse->status !== 'open' || $caisse
                ->closed_at !== null)) {
                return back()->withErrors(['cash_register' => 'Cet encaissement appartient à une caisse déjà comptée ou tenue par une autre personne : il ne s\'annule plus ici.']);
            }
        }

        $order->update([
            'payment_status' => 'unpaid',
            'payment_method' => null,
            'amount_paid' => 0,
            'paid_at' => null,
            'paid_by' => null,
            'cash_register_session_id' => null,
        ]);

        return redirect()
            ->route('restaurant.billing.show', $order)
            ->with('success', 'Commande repassee en impayee.');
    }

    public function receipt(RestaurantCustomerOrder $order): View
    {
        $this->assertVisible($order);

        $order->load(['items', 'booking.room', 'booking.customer', 'booking.guests']);

        return view('restaurant.billing.receipt', [
            'order' => $order,
        ]);
    }

    /**
     * La réception ne voit, dans les restaurants, que les notes reportées sur
     * un séjour : celles qu'elle retrouvera sur la facture du client.
     */
    private function assertVisible(RestaurantCustomerOrder $order): void
    {
        abort_if($order->booking_id === null && app(RestaurantContext::class)->residentsSeulement(Auth::user()), 404);
    }
}
