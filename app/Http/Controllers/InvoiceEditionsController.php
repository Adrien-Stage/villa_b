<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\MinibarCheck;
use App\Models\PointOfSale;
use App\Models\PurchaseRequest;
use App\Models\ReceptionSale;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBuffetEntry;
use App\Models\RestaurantCustomerOrder;
use App\Models\ShopOrder;
use App\Models\SupplierInvoice;
use App\Services\ClientInvoiceLedgerHelper;
use App\Services\SupplierSettlement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceEditionsController extends Controller
{
    private const PAGE_SIZE = 15;

    private const CUSTOMER_STATUSES = [
        'draft' => 'Brouillon',
        'sent' => 'Émise',
        'paid' => 'Réglée',
        'overdue' => 'En retard',
        'cancelled' => 'Annulée',
    ];

    private const SUPPLIER_STATUSES = [
        'draft' => 'Brouillon',
        'unpaid' => 'Impayée',
        'partial' => 'Partiellement réglée',
        'paid' => 'Réglée',
    ];

    private const METHOD_LABELS = [
        'cash' => 'Espèces',
        'mtn_momo' => 'MTN Money',
        'orange_money' => 'Orange Money',
        'mobile_money' => 'Mobile Money (historique)',
        'card' => 'Carte bancaire',
        'stripe' => 'Carte bancaire',
        'bank_transfer' => 'Virement bancaire',
        'transfer' => 'Virement bancaire',
        'check' => 'Chèque',
        'room_charge' => 'Reporté sur séjour',
        'other' => 'Autre',
    ];

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $tab = $filters['tab'] ?? 'clients';
        $posOptions = [];

        if ($tab === 'clients') {
            $allClientDocs = $this->collectClientDocuments($filters, $posOptions);
            $page = max(1, (int) ($filters['clients_page'] ?? 1));
            $items = $allClientDocs->slice(($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE)->values();
            $invoices = (new LengthAwarePaginator(
                $items,
                $allClientDocs->count(),
                self::PAGE_SIZE,
                $page,
                [
                    'path' => $request->url(),
                    'pageName' => 'clients_page',
                ]
            ))->appends($request->except('clients_page'));

            $statusOptions = self::CUSTOMER_STATUSES;
            $serviceOptions = [
                'hebergement' => 'Hébergement',
                'minibar' => 'Mini-bar',
                'restaurant' => 'Restaurant & Buffets',
                'banquet' => 'Banquets',
                'boutique' => 'Boutique',
            ];
        } else {
            $invoices = $this->supplierInvoices($filters)
                ->paginate(self::PAGE_SIZE, ['*'], 'suppliers_page')
                ->withQueryString();
            $invoices->getCollection()->transform(function (SupplierInvoice $invoice) {
                $invoice->setAttribute(
                    'edition_status',
                    $this->supplierStatus($invoice, (int) $invoice->remaining_balance)
                );

                return $invoice;
            });
            $statusOptions = self::SUPPLIER_STATUSES;
            $serviceOptions = PurchaseRequest::DEPARTMENTS + [
                'non_renseigne' => 'Service non renseigné',
            ];
        }

        return view('editions.invoices.index', [
            'tab' => $tab,
            'filters' => $filters,
            'invoices' => $invoices,
            'statusOptions' => $statusOptions,
            'serviceOptions' => $serviceOptions,
            'posOptions' => $posOptions,
        ]);
    }

    public function show(Request $request, string $type, string $invoice): View
    {
        abort_unless(in_array($type, ['clients', 'fournisseurs'], true), 404);

        $listUrl = route('editions.factures.index', array_merge($request->query(), ['tab' => $type]));

        if ($type === 'clients') {
            if (ctype_digit($invoice) || str_starts_with($invoice, 'inv-')) {
                $id = ctype_digit($invoice) ? (int) $invoice : (int) substr($invoice, 4);
                $facture = Invoice::query()
                    ->with(['customer', 'booking.room.roomType', 'items', 'payments.processedBy'])
                    ->findOrFail($id);
                $releveMinibar = MinibarCheck::query()
                    ->with(['room', 'booking'])
                    ->where('invoice_id', $facture->id)
                    ->first();
                $pdfAvailable = $facture->pdf_path !== null
                    && Storage::disk(config('filesystems.default'))->exists($facture->pdf_path);

                $linkedEntry = Schema::hasTable('journal_entries')
                    ? app(ClientInvoiceLedgerHelper::class)->activeEntryForSource(Invoice::class, $facture->id)
                    : null;

                return view('editions.invoices.show', [
                    'type' => $type,
                    'invoice' => $facture,
                    'posDocument' => null,
                    'editionKey' => (string) $facture->id,
                    'linkedEntry' => $linkedEntry,
                    'status' => self::CUSTOMER_STATUSES[$facture->status] ?? $facture->status,
                    'service' => $facture->isComplementaire() ? 'Mini-bar' : 'Hébergement',
                    'posLabel' => $facture->isComplementaire() ? 'Mini-bar' : 'Hôtel / Hébergement',
                    'listUrl' => $listUrl,
                    'releveMinibar' => $releveMinibar,
                    'pdfAvailable' => $pdfAvailable,
                    'supplierPayments' => collect(),
                    'remainingBalance' => (int) $facture->balance_due,
                    'supplierStatuses' => self::SUPPLIER_STATUSES,
                ]);
            }

            $posDocument = $this->resolvePosDocument($invoice);
            $helper = app(ClientInvoiceLedgerHelper::class);
            $resolvedPos = Schema::hasTable('journal_entries') ? $helper->resolveForLedger($invoice) : null;
            $linkedEntry = $resolvedPos
                ? $helper->activeEntryForSource($resolvedPos['source_type'], $resolvedPos['source_id'])
                : null;

            return view('editions.invoices.show', [
                'type' => $type,
                'invoice' => null,
                'posDocument' => $posDocument,
                'editionKey' => $invoice,
                'linkedEntry' => $linkedEntry,
                'status' => $posDocument['status_label'],
                'service' => $posDocument['service_label'],
                'posLabel' => $posDocument['pos_label'],
                'listUrl' => $listUrl,
                'releveMinibar' => null,
                'pdfAvailable' => false,
                'supplierPayments' => collect(),
                'remainingBalance' => (int) $posDocument['balance_due'],
                'supplierStatuses' => self::SUPPLIER_STATUSES,
            ]);
        }

        abort_unless(ctype_digit($invoice), 404);
        $facture = SupplierInvoice::query()
            ->with(['supplier', 'purchaseOrder.purchaseRequest', 'createdBy'])
            ->findOrFail((int) $invoice);
        $remainingBalance = $facture->posted_at === null
            ? null
            : app(SupplierSettlement::class)->balance($facture, Carbon::today());
        $supplierPayments = JournalEntry::query()
            ->where('source_type', SupplierInvoice::class)
            ->where('source_id', $facture->id)
            ->where('schema', 'like', 'supplier_settlement:%')
            ->whereNotNull('posted_at')
            ->with('lines')
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        return view('editions.invoices.show', [
            'type' => $type,
            'invoice' => $facture,
            'posDocument' => null,
            'status' => self::SUPPLIER_STATUSES[$this->supplierStatus($facture, (int) $remainingBalance)],
            'listUrl' => $listUrl,
            'releveMinibar' => null,
            'pdfAvailable' => false,
            'supplierPayments' => $supplierPayments,
            'remainingBalance' => $remainingBalance,
            'supplierStatuses' => self::SUPPLIER_STATUSES,
        ]);
    }

    public function attachment(Invoice $invoice): StreamedResponse
    {
        abort_unless($invoice->pdf_path, 404);

        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($invoice->pdf_path), 404);

        return $disk->response(
            $invoice->pdf_path,
            $invoice->invoice_number.'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $posOptions
     * @return Collection<int, array<string, mixed>>
     */
    private function collectClientDocuments(array $filters, array &$posOptions): Collection
    {
        $points = Schema::hasTable('points_of_sale')
            ? PointOfSale::query()->orderBy('sort_order')->get()->keyBy('id')
            : collect();
        $hotelPos = $points->firstWhere('kind', PointOfSale::KIND_HEBERGEMENT);
        $minibarPos = $points->firstWhere('kind', PointOfSale::KIND_MINI_BAR);
        $banquetPos = $points->firstWhere('kind', PointOfSale::KIND_BANQUET);
        $boutiquePos = $points->firstWhere('kind', PointOfSale::KIND_BOUTIQUE);
        $restoPos = $points->firstWhere('kind', PointOfSale::KIND_RESTAURATION);

        $docs = collect();

        // 1. Factures Hébergement & Mini-bar (table invoices)
        foreach (Invoice::query()->with(['customer', 'booking'])->get() as $inv) {
            $isMini = $inv->isComplementaire();
            $pos = $isMini ? $minibarPos : $hotelPos;
            $posKey = $isMini ? ($minibarPos ? 'pos_'.$minibarPos->id : 'service_minibar') : ($hotelPos ? 'pos_'.$hotelPos->id : 'service_hebergement');
            $posLabel = $isMini ? ($minibarPos?->name ?? 'Mini-bar') : ($hotelPos?->name ?? 'Hôtel');

            $docs->push([
                'edition_key' => (string) $inv->id,
                'number' => $inv->invoice_number,
                'date' => $inv->invoice_date,
                'sort_ts' => $inv->invoice_date?->timestamp ?? 0,
                'id' => (int) $inv->id,
                'third_party' => $inv->customer?->full_name ?? 'Client non renseigné',
                'pos_key' => $posKey,
                'pos_label' => $posLabel,
                'service_code' => $isMini ? 'minibar' : 'hebergement',
                'service_label' => $isMini ? 'Mini-bar' : 'Hébergement',
                'status_code' => $inv->status,
                'total' => (int) $inv->total_amount,
            ]);
        }

        // 2. Ventes directes POS Réception (rattachées au même POS Hôtel / Hébergement)
        if (Schema::hasTable('reception_sales')) {
            foreach (ReceptionSale::query()->with(['customer', 'pointOfSale'])->where('payment_status', 'paid')->get() as $sale) {
                $pos = $sale->pointOfSale ?? $hotelPos;
                $date = $sale->paid_at ?? $sale->created_at;
                $docs->push([
                    'edition_key' => 'rec-'.$sale->id,
                    'number' => $sale->sale_number ?: ('H-#'.$sale->id),
                    'date' => $date,
                    'sort_ts' => $date?->timestamp ?? 0,
                    'id' => (int) $sale->id,
                    'third_party' => $sale->customer?->full_name ?: ($sale->customer_name ?: 'Client de passage'),
                    'pos_key' => $pos ? 'pos_'.$pos->id : 'service_hebergement',
                    'pos_label' => $pos?->name ?? 'Hôtel',
                    'service_code' => 'hebergement',
                    'service_label' => 'Hébergement',
                    'status_code' => 'paid',
                    'total' => (int) $sale->total_amount,
                ]);
            }
        }

        // 3. Commandes Restaurant
        if (Schema::hasTable('restaurant_customer_orders')) {
            foreach (RestaurantCustomerOrder::query()->with('pointOfSale')->where('payment_status', 'paid')->get() as $ord) {
                $pos = $ord->pointOfSale ?? $restoPos;
                $date = $ord->paid_at ?? $ord->placed_at ?? $ord->created_at;
                $docs->push([
                    'edition_key' => 'res-'.$ord->id,
                    'number' => $ord->invoice_number ?: ('RES-#'.$ord->id),
                    'date' => $date,
                    'sort_ts' => $date?->timestamp ?? 0,
                    'id' => (int) $ord->id,
                    'third_party' => $ord->customer_name ?: ($ord->table_number ? "Table {$ord->table_number}" : 'Client restaurant'),
                    'pos_key' => $pos ? 'pos_'.$pos->id : 'service_restaurant',
                    'pos_label' => $pos?->name ?? 'Restaurant',
                    'service_code' => 'restaurant',
                    'service_label' => 'Restaurant',
                    'status_code' => 'paid',
                    'total' => (int) ($ord->amount_paid ?: $ord->total_amount),
                ]);
            }
        }

        // 4. Buffets
        if (Schema::hasTable('restaurant_buffet_entries')) {
            foreach (RestaurantBuffetEntry::query()->with('pointOfSale')->where('payment_method', '!=', 'room_charge')->where('amount', '>', 0)->get() as $buf) {
                $pos = $buf->pointOfSale ?? $restoPos;
                $date = $buf->created_at;
                $docs->push([
                    'edition_key' => 'buf-'.$buf->id,
                    'number' => $buf->invoice_number ?: ('BUF-#'.$buf->id),
                    'date' => $date,
                    'sort_ts' => $date?->timestamp ?? 0,
                    'id' => (int) $buf->id,
                    'third_party' => 'Client buffet',
                    'pos_key' => $pos ? 'pos_'.$pos->id : 'service_restaurant',
                    'pos_label' => $pos?->name ?? 'Restaurant',
                    'service_code' => 'restaurant',
                    'service_label' => 'Buffet',
                    'status_code' => 'paid',
                    'total' => (int) $buf->amount,
                ]);
            }
        }

        // 5. Banquets
        if (Schema::hasTable('restaurant_banquets')) {
            foreach (RestaurantBanquet::query()->with(['customer', 'pointOfSale', 'payments'])->get() as $bqt) {
                $pos = $banquetPos ?? $bqt->pointOfSale;
                $date = $bqt->event_date ?? $bqt->created_at;
                $paid = (int) $bqt->payments->sum('amount');
                $statusCode = match ($bqt->status) {
                    RestaurantBanquet::SOLDE => 'paid',
                    RestaurantBanquet::ANNULE => 'cancelled',
                    RestaurantBanquet::DEVIS => 'draft',
                    default => $paid >= (int) $bqt->total_amount && $bqt->total_amount > 0 ? 'paid' : 'sent',
                };
                $docs->push([
                    'edition_key' => 'bqt-'.$bqt->id,
                    'number' => $bqt->reference,
                    'date' => $date,
                    'sort_ts' => $date?->timestamp ?? 0,
                    'id' => (int) $bqt->id,
                    'third_party' => $bqt->client_name ?: ($bqt->customer?->full_name ?? $bqt->title),
                    'pos_key' => $banquetPos ? 'pos_'.$banquetPos->id : 'service_banquet',
                    'pos_label' => $banquetPos?->name ?? 'Banquets',
                    'service_code' => 'banquet',
                    'service_label' => 'Banquet',
                    'status_code' => $statusCode,
                    'total' => (int) $bqt->total_amount,
                ]);
            }
        }

        // 6. Ventes Boutique
        if (Schema::hasTable('shop_orders')) {
            foreach (ShopOrder::query()->with(['customer', 'pointOfSale'])->where('payment_status', 'paid')->get() as $shop) {
                $pos = $shop->pointOfSale ?? $boutiquePos;
                $date = $shop->paid_at ?? $shop->created_at;
                $docs->push([
                    'edition_key' => 'shop-'.$shop->id,
                    'number' => $shop->order_number,
                    'date' => $date,
                    'sort_ts' => $date?->timestamp ?? 0,
                    'id' => (int) $shop->id,
                    'third_party' => $shop->customer?->full_name ?: ($shop->customer_name ?: 'Client boutique'),
                    'pos_key' => $pos ? 'pos_'.$pos->id : 'service_boutique',
                    'pos_label' => $pos?->name ?? 'Boutique',
                    'service_code' => 'boutique',
                    'service_label' => 'Boutique',
                    'status_code' => 'paid',
                    'total' => (int) $shop->total_amount,
                ]);
            }
        }

        // Liste des POS disponibles pour le filtre
        $posOptions = $docs
            ->pluck('pos_label', 'pos_key')
            ->unique()
            ->sort()
            ->all();

        $filtered = $docs->filter(function (array $doc) use ($filters): bool {
            if (! empty($filters['date']) && $doc['date']?->toDateString() !== $filters['date']) {
                return false;
            }
            if (! empty($filters['from']) && ($doc['date'] === null || $doc['date']->toDateString() < $filters['from'])) {
                return false;
            }
            if (! empty($filters['to']) && ($doc['date'] === null || $doc['date']->toDateString() > $filters['to'])) {
                return false;
            }
            if (! empty($filters['service']) && $doc['service_code'] !== $filters['service']) {
                return false;
            }
            if (! empty($filters['pos']) && $doc['pos_key'] !== $filters['pos']) {
                return false;
            }
            if (! empty($filters['status']) && $doc['status_code'] !== $filters['status']) {
                return false;
            }
            if ($searchText = trim((string) ($filters['q'] ?? ''))) {
                $needle = mb_strtolower($searchText);
                $numMatch = str_contains(mb_strtolower((string) $doc['number']), $needle);
                $terms = preg_split('/\s+/', $needle, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $partyLower = mb_strtolower((string) $doc['third_party']);
                $partyMatch = $terms !== [];
                foreach ($terms as $t) {
                    if (! str_contains($partyLower, $t)) {
                        $partyMatch = false;
                        break;
                    }
                }
                if (! $numMatch && ! $partyMatch) {
                    return false;
                }
            }

            return true;
        });

        return $filtered->sort(static function (array $a, array $b): int {
            $dA = $a['date']?->toDateString() ?? '';
            $dB = $b['date']?->toDateString() ?? '';
            if ($dA !== $dB) {
                return strcmp($dB, $dA);
            }
            if ($a['sort_ts'] !== $b['sort_ts']) {
                return $b['sort_ts'] <=> $a['sort_ts'];
            }

            return $b['id'] <=> $a['id'];
        })->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePosDocument(string $key): array
    {
        if (str_starts_with($key, 'shop-')) {
            $order = ShopOrder::query()->with(['items.product', 'customer', 'pointOfSale', 'createdBy'])->findOrFail((int) substr($key, 5));
            $paid = $order->payment_status === 'paid' ? (int) $order->total_amount : 0;

            return [
                'number' => $order->order_number,
                'date' => $order->paid_at ?? $order->created_at,
                'created_at' => $order->created_at,
                'pos_label' => $order->pointOfSale?->name ?? 'Boutique',
                'service_label' => 'Boutique',
                'origin_label' => 'Vente boutique #'.$order->id,
                'author' => $order->createdBy?->name ?? 'Non enregistré',
                'customer_name' => $order->customer?->full_name ?: ($order->customer_name ?: 'Client boutique'),
                'status_code' => $order->payment_status === 'paid' ? 'paid' : 'sent',
                'status_label' => $order->payment_status === 'paid' ? 'Réglée' : 'En attente',
                'subtotal' => (int) ($order->subtotal ?: $order->total_amount),
                'tax_amount' => (int) $order->tax_amount,
                'total_amount' => (int) $order->total_amount,
                'paid_amount' => $paid,
                'balance_due' => max(0, (int) $order->total_amount - $paid),
                'lines' => $order->items->map(fn ($i) => [
                    'description' => $i->product?->name ?? ('Article #'.$i->shop_product_id),
                    'category' => 'Boutique',
                    'quantity' => $i->quantity,
                    'unit_price' => (int) $i->unit_price,
                    'total_price' => (int) $i->item_total,
                ])->all(),
                'payments' => $order->payment_status === 'paid' ? [[
                    'method' => self::METHOD_LABELS[$order->payment_method] ?? (string) $order->payment_method,
                    'date' => $order->paid_at ?? $order->created_at,
                    'reference' => $order->order_number,
                    'amount' => (int) $order->total_amount,
                    'actor' => $order->createdBy?->name,
                ]] : [],
                'notes' => $order->notes,
            ];
        }

        if (str_starts_with($key, 'res-')) {
            $order = RestaurantCustomerOrder::query()->with(['items', 'pointOfSale', 'paidBy', 'createdBy'])->findOrFail((int) substr($key, 4));
            $paid = $order->payment_status === 'paid' ? (int) ($order->amount_paid ?: $order->total_amount) : 0;

            return [
                'number' => $order->invoice_number ?: ('RES-#'.$order->id),
                'date' => $order->paid_at ?? $order->placed_at ?? $order->created_at,
                'created_at' => $order->created_at,
                'pos_label' => $order->pointOfSale?->name ?? 'Restaurant',
                'service_label' => 'Restaurant',
                'origin_label' => $order->table_number ? "Table {$order->table_number}" : "Commande #{$order->id}",
                'author' => $order->createdBy?->name ?? 'Non enregistré',
                'customer_name' => $order->customer_name ?: ($order->table_number ? "Table {$order->table_number}" : 'Client restaurant'),
                'status_code' => $order->payment_status === 'paid' ? 'paid' : 'sent',
                'status_label' => $order->payment_status === 'paid' ? 'Réglée' : 'En attente',
                'subtotal' => (int) $order->total_amount,
                'tax_amount' => 0,
                'total_amount' => (int) $order->total_amount,
                'paid_amount' => $paid,
                'balance_due' => max(0, (int) $order->total_amount - $paid),
                'lines' => $order->items->map(fn ($i) => [
                    'description' => $i->item_name,
                    'category' => 'Restaurant',
                    'quantity' => $i->quantity,
                    'unit_price' => (int) $i->unit_price,
                    'total_price' => (int) $i->total_price,
                ])->all(),
                'payments' => $paid > 0 ? [[
                    'method' => self::METHOD_LABELS[$order->payment_method] ?? (string) $order->payment_method,
                    'date' => $order->paid_at ?? $order->created_at,
                    'reference' => $order->invoice_number ?: ('RES-#'.$order->id),
                    'amount' => $paid,
                    'actor' => $order->paidBy?->name ?? $order->createdBy?->name,
                ]] : [],
                'notes' => $order->notes,
            ];
        }

        if (str_starts_with($key, 'rec-')) {
            $sale = ReceptionSale::query()->with(['items', 'customer', 'pointOfSale', 'user'])->findOrFail((int) substr($key, 4));
            $paid = $sale->payment_status === 'paid' ? (int) $sale->total_amount : 0;

            return [
                'number' => $sale->sale_number ?: ('H-#'.$sale->id),
                'date' => $sale->paid_at ?? $sale->created_at,
                'created_at' => $sale->created_at,
                'pos_label' => $sale->pointOfSale?->name ?? 'Hôtel',
                'service_label' => 'Hébergement',
                'origin_label' => 'Vente directe réception #'.$sale->id,
                'author' => $sale->user?->name ?? 'Non enregistré',
                'customer_name' => $sale->customer?->full_name ?: ($sale->customer_name ?: 'Client de passage'),
                'status_code' => $sale->payment_status === 'paid' ? 'paid' : 'sent',
                'status_label' => $sale->payment_status === 'paid' ? 'Réglée' : 'En attente',
                'subtotal' => (int) ($sale->subtotal ?: $sale->total_amount),
                'tax_amount' => (int) $sale->tax_amount,
                'total_amount' => (int) $sale->total_amount,
                'paid_amount' => $paid,
                'balance_due' => max(0, (int) $sale->total_amount - $paid),
                'lines' => $sale->items->map(fn ($i) => [
                    'description' => $i->name,
                    'category' => $i->category ?? 'Prestation',
                    'quantity' => $i->quantity,
                    'unit_price' => (int) $i->unit_price,
                    'total_price' => (int) $i->total_price,
                ])->all(),
                'payments' => $paid > 0 ? [[
                    'method' => self::METHOD_LABELS[$sale->payment_method] ?? (string) $sale->payment_method,
                    'date' => $sale->paid_at ?? $sale->created_at,
                    'reference' => $sale->sale_number,
                    'amount' => $paid,
                    'actor' => $sale->user?->name,
                ]] : [],
                'notes' => $sale->notes,
            ];
        }

        if (str_starts_with($key, 'bqt-')) {
            $banquet = RestaurantBanquet::query()->with(['customer', 'pointOfSale', 'payments.paidBy', 'createdBy'])->findOrFail((int) substr($key, 4));
            $paid = (int) $banquet->payments->sum('amount');
            $banquetPos = PointOfSale::query()->ofKind(PointOfSale::KIND_BANQUET)->first();

            return [
                'number' => $banquet->reference,
                'date' => $banquet->event_date ?? $banquet->created_at,
                'created_at' => $banquet->created_at,
                'pos_label' => $banquetPos?->name ?? 'Banquets',
                'service_label' => 'Banquet',
                'origin_label' => $banquet->title,
                'author' => $banquet->createdBy?->name ?? 'Non enregistré',
                'customer_name' => $banquet->client_name ?: ($banquet->customer?->full_name ?? 'Client banquet'),
                'status_code' => $banquet->status === RestaurantBanquet::SOLDE ? 'paid' : 'sent',
                'status_label' => RestaurantBanquet::STATUTS[$banquet->status] ?? $banquet->status,
                'subtotal' => (int) $banquet->total_amount,
                'tax_amount' => 0,
                'total_amount' => (int) $banquet->total_amount,
                'paid_amount' => $paid,
                'balance_due' => max(0, (int) $banquet->total_amount - $paid),
                'lines' => array_filter([
                    [
                        'description' => "Banquet : {$banquet->title} ({$banquet->covers} couvert(s))",
                        'category' => 'Banquet',
                        'quantity' => $banquet->covers,
                        'unit_price' => (int) $banquet->price_per_cover,
                        'total_price' => (int) $banquet->covers * (int) $banquet->price_per_cover,
                    ],
                    $banquet->extras_amount > 0 ? [
                        'description' => 'Prestations annexes / Extras banquet',
                        'category' => 'Extras',
                        'quantity' => 1,
                        'unit_price' => (int) $banquet->extras_amount,
                        'total_price' => (int) $banquet->extras_amount,
                    ] : null,
                ]),
                'payments' => $banquet->payments->map(fn ($p) => [
                    'method' => self::METHOD_LABELS[$p->payment_method] ?? (string) $p->payment_method,
                    'date' => $p->paid_at,
                    'reference' => $p->receiptReference(),
                    'amount' => (int) $p->amount,
                    'actor' => $p->paidBy?->name,
                ])->all(),
                'notes' => $banquet->notes,
            ];
        }

        if (str_starts_with($key, 'buf-')) {
            $entry = RestaurantBuffetEntry::query()->with(['service', 'pointOfSale', 'recordedBy'])->findOrFail((int) substr($key, 4));

            return [
                'number' => $entry->invoice_number ?: ('BUF-#'.$entry->id),
                'date' => $entry->created_at,
                'created_at' => $entry->created_at,
                'pos_label' => $entry->pointOfSale?->name ?? 'Restaurant',
                'service_label' => 'Buffet',
                'origin_label' => 'Entrée buffet #'.$entry->id,
                'author' => $entry->recordedBy?->name ?? 'Non enregistré',
                'customer_name' => 'Client buffet',
                'status_code' => 'paid',
                'status_label' => 'Réglée',
                'subtotal' => (int) $entry->amount,
                'tax_amount' => 0,
                'total_amount' => (int) $entry->amount,
                'paid_amount' => (int) $entry->amount,
                'balance_due' => 0,
                'lines' => [[
                    'description' => "Buffet ({$entry->adults} adulte(s), {$entry->children} enfant(s))",
                    'category' => 'Buffet',
                    'quantity' => 1,
                    'unit_price' => (int) $entry->amount,
                    'total_price' => (int) $entry->amount,
                ]],
                'payments' => [[
                    'method' => self::METHOD_LABELS[$entry->payment_method] ?? (string) $entry->payment_method,
                    'date' => $entry->created_at,
                    'reference' => $entry->invoice_number ?: ('BUF-#'.$entry->id),
                    'amount' => (int) $entry->amount,
                    'actor' => $entry->recordedBy?->name,
                ]],
                'notes' => $entry->notes,
            ];
        }

        abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'tab' => ['nullable', Rule::in(['clients', 'fournisseurs'])],
            'q' => ['nullable', 'string', 'max:120'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'service' => ['nullable', 'string', 'max:50'],
            'pos' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'clients_page' => ['nullable', 'integer', 'min:1'],
            'suppliers_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $validator->after(function ($validator) {
            $data = $validator->getData();
            $errors = $validator->errors();

            if (($data['date'] ?? null) && (($data['from'] ?? null) || ($data['to'] ?? null))
                && ! $errors->has('date') && ! $errors->has('from') && ! $errors->has('to')) {
                $errors->add('date', 'Choisissez une date précise ou une période, pas les deux.');
            }

            if (($data['from'] ?? null) && ($data['to'] ?? null)
                && ! $errors->has('from') && ! $errors->has('to')
                && $data['to'] < $data['from']) {
                $errors->add('to', 'La date de fin doit être égale ou postérieure à la date de début.');
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SupplierInvoice>
     */
    private function supplierInvoices(array $filters): Builder
    {
        $query = SupplierInvoice::query()
            ->leftJoinSub($this->supplierBalances(), 'supplier_balances', function (JoinClause $join) {
                $join->on('supplier_balances.invoice_id', '=', 'supplier_invoices.id');
            })
            ->select('supplier_invoices.*')
            ->selectRaw('COALESCE(supplier_balances.balance, 0) AS remaining_balance')
            ->with(['supplier', 'purchaseOrder.purchaseRequest']);
        $this->applyDates($query, 'supplier_invoices.invoice_date', $filters);

        if (! empty($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($search) {
                $query->where('supplier_invoices.number', 'like', $search)
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $search));
            });
        }

        if (! empty($filters['service'])) {
            if (array_key_exists($filters['service'], PurchaseRequest::DEPARTMENTS)) {
                $query->whereHas('purchaseOrder.purchaseRequest', fn (Builder $purchaseRequest) => $purchaseRequest
                    ->where('department', $filters['service']));
            } elseif ($filters['service'] === 'non_renseigne') {
                $query->whereDoesntHave(
                    'purchaseOrder.purchaseRequest',
                    fn (Builder $purchaseRequest) => $purchaseRequest->whereNotNull('department')
                );
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (! empty($filters['status'])) {
            match ($filters['status']) {
                'draft' => $query->whereNull('supplier_invoices.posted_at'),
                'unpaid' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->where('supplier_invoices.net_payable', '>', 0)
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) >= supplier_invoices.net_payable'),
                'partial' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) > 0')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) < supplier_invoices.net_payable'),
                'paid' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) <= 0'),
                default => $query->whereRaw('1 = 0'),
            };
        }

        return $query->orderByDesc('supplier_invoices.invoice_date')
            ->orderByDesc('supplier_invoices.id');
    }

    private function supplierBalances(): \Illuminate\Database\Query\Builder
    {
        $sourceEntries = DB::table('journal_entries')
            ->select(['id', 'source_id'])
            ->where('source_type', SupplierInvoice::class);

        return DB::table('journal_entry_lines as supplier_lines')
            ->join('journal_entries as supplier_entries', 'supplier_entries.id', '=', 'supplier_lines.journal_entry_id')
            ->leftJoinSub($sourceEntries, 'invoice_entries', function (JoinClause $join) {
                $join->on('invoice_entries.id', '=', 'supplier_entries.id')
                    ->orOn('invoice_entries.id', '=', 'supplier_entries.reverses_id');
            })
            ->whereNotNull('invoice_entries.source_id')
            ->where('supplier_lines.account_code', Account::SUPPLIERS)
            ->whereNotNull('supplier_entries.posted_at')
            ->whereDate('supplier_entries.entry_date', '<=', today())
            ->groupBy('invoice_entries.source_id')
            ->select('invoice_entries.source_id as invoice_id')
            ->selectRaw('SUM(supplier_lines.credit) - SUM(supplier_lines.debit) AS balance');
    }

    /**
     * @param  Builder<SupplierInvoice>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDates(Builder $query, string $column, array $filters): void
    {
        if (! empty($filters['date'])) {
            $query->whereDate($column, $filters['date']);

            return;
        }

        if (! empty($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }

    private function supplierStatus(SupplierInvoice $invoice, int $balance): string
    {
        if ($invoice->posted_at === null) {
            return 'draft';
        }

        if ($balance <= 0) {
            return 'paid';
        }

        return $balance < $invoice->net_payable ? 'partial' : 'unpaid';
    }
}
