<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PointOfSale;
use App\Models\ReceptionSale;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBuffetEntry;
use App\Models\RestaurantCustomerOrder;
use App\Models\ShopOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Pont entre les factures clients multi-POS et le Grand livre SYSCOHADA.
 *
 * Résout toute facture client par sa clé canonique d'édition (séjour,
 * mini-bar, POS Réception, restaurant, buffet, banquet, boutique), pré-calcule
 * les lignes Débit/Crédit suggérées et suit son état de comptabilisation.
 */
class ClientInvoiceLedgerHelper
{
    public const MANUAL_CORRECTION_PREFIX = 'manual_correction_';

    public function __construct(private readonly TaxationService $taxation) {}

    /**
     * Liste les factures clients récentes avec leur statut au grand livre.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listSelectableInvoices(int $limitPerSource = 150): Collection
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

        foreach (Invoice::query()->with(['customer', 'booking'])->orderByDesc('invoice_date')->orderByDesc('id')->limit($limitPerSource)->get() as $inv) {
            $isMini = $inv->isComplementaire();
            $docs->push([
                'edition_key' => (string) $inv->id,
                'number' => $inv->invoice_number,
                'date' => $inv->invoice_date,
                'third_party' => $inv->customer?->full_name ?? 'Client non renseigné',
                'customer_id' => $inv->customer_id,
                'pos_label' => $isMini ? ($minibarPos?->name ?? 'Mini-bar') : ($hotelPos?->name ?? 'Hôtel'),
                'service_label' => $isMini ? 'Mini-bar' : 'Hébergement',
                'total' => (int) $inv->total_amount,
                'source_type' => Invoice::class,
                'source_id' => (int) $inv->id,
            ]);
        }

        if (Schema::hasTable('reception_sales')) {
            foreach (ReceptionSale::query()->with(['customer', 'pointOfSale'])->where('payment_status', 'paid')->orderByDesc('id')->limit($limitPerSource)->get() as $sale) {
                $docs->push([
                    'edition_key' => 'rec-'.$sale->id,
                    'number' => $sale->sale_number ?: ('H-#'.$sale->id),
                    'date' => $sale->paid_at ?? $sale->created_at,
                    'third_party' => $sale->customer?->full_name ?: ($sale->customer_name ?: 'Client de passage'),
                    'customer_id' => $sale->customer_id,
                    'pos_label' => ($sale->pointOfSale ?? $hotelPos)?->name ?? 'Hôtel',
                    'service_label' => 'POS Réception',
                    'total' => (int) $sale->total_amount,
                    'source_type' => ReceptionSale::class,
                    'source_id' => (int) $sale->id,
                ]);
            }
        }

        if (Schema::hasTable('restaurant_customer_orders')) {
            foreach (RestaurantCustomerOrder::query()->with(['booking'])->where('payment_status', 'paid')->orderByDesc('id')->limit($limitPerSource)->get() as $ord) {
                $ordPos = $ord->point_of_sale_id ? $points->get($ord->point_of_sale_id) : null;
                $docs->push([
                    'edition_key' => 'res-'.$ord->id,
                    'number' => $ord->invoice_number ?: ('RES-#'.$ord->id),
                    'date' => $ord->paid_at ?? $ord->placed_at ?? $ord->created_at,
                    'third_party' => $ord->customer_name ?: ($ord->table_number ? "Table {$ord->table_number}" : 'Client restaurant'),
                    'customer_id' => $ord->booking?->customer_id,
                    'pos_label' => ($ordPos ?? $restoPos)?->name ?? 'Restaurant',
                    'service_label' => 'Restaurant',
                    'total' => (int) ($ord->amount_paid ?: $ord->total_amount),
                    'source_type' => RestaurantCustomerOrder::class,
                    'source_id' => (int) $ord->id,
                ]);
            }
        }

        if (Schema::hasTable('restaurant_buffet_entries')) {
            foreach (RestaurantBuffetEntry::query()->with(['booking'])->where('payment_method', '!=', 'room_charge')->where('amount', '>', 0)->orderByDesc('id')->limit($limitPerSource)->get() as $buf) {
                $bufPos = $buf->point_of_sale_id ? $points->get($buf->point_of_sale_id) : null;
                $docs->push([
                    'edition_key' => 'buf-'.$buf->id,
                    'number' => $buf->invoice_number ?: ('BUF-#'.$buf->id),
                    'date' => $buf->created_at,
                    'third_party' => 'Client buffet',
                    'customer_id' => $buf->booking?->customer_id,
                    'pos_label' => ($bufPos ?? $restoPos)?->name ?? 'Restaurant',
                    'service_label' => 'Buffet',
                    'total' => (int) $buf->amount,
                    'source_type' => RestaurantBuffetEntry::class,
                    'source_id' => (int) $buf->id,
                ]);
            }
        }

        if (Schema::hasTable('restaurant_banquets')) {
            foreach (RestaurantBanquet::query()->with(['customer'])->orderByDesc('id')->limit($limitPerSource)->get() as $bqt) {
                $bqtPos = $bqt->point_of_sale_id ? $points->get($bqt->point_of_sale_id) : null;
                $docs->push([
                    'edition_key' => 'bqt-'.$bqt->id,
                    'number' => $bqt->reference,
                    'date' => $bqt->event_date ?? $bqt->created_at,
                    'third_party' => $bqt->client_name ?: ($bqt->customer?->full_name ?? $bqt->title),
                    'customer_id' => $bqt->customer_id,
                    'pos_label' => ($banquetPos ?? $bqtPos)?->name ?? 'Banquets',
                    'service_label' => 'Banquet',
                    'total' => (int) $bqt->total_amount,
                    'source_type' => RestaurantBanquet::class,
                    'source_id' => (int) $bqt->id,
                ]);
            }
        }

        if (Schema::hasTable('shop_orders')) {
            foreach (ShopOrder::query()->with(['customer', 'booking', 'pointOfSale'])->where('payment_status', 'paid')->orderByDesc('id')->limit($limitPerSource)->get() as $shop) {
                $docs->push([
                    'edition_key' => 'shop-'.$shop->id,
                    'kind' => 'client',
                    'due_date' => null,
                    'number' => $shop->order_number,
                    'date' => $shop->paid_at ?? $shop->created_at,
                    'third_party' => $shop->customer?->full_name ?: ($shop->customer_name ?: 'Client boutique'),
                    'customer_id' => $shop->customer_id ?? $shop->booking?->customer_id,
                    'pos_label' => ($shop->pointOfSale ?? $boutiquePos)?->name ?? 'Boutique',
                    'service_label' => 'Boutique',
                    'total' => (int) $shop->total_amount,
                    'source_type' => ShopOrder::class,
                    'source_id' => (int) $shop->id,
                ]);
            }
        }

        if (Schema::hasTable('supplier_invoices')) {
            foreach (SupplierInvoice::query()->with('supplier')->orderByDesc('invoice_date')->orderByDesc('id')->limit($limitPerSource)->get() as $sup) {
                $docs->push([
                    'edition_key' => 'sup-'.$sup->id,
                    'kind' => 'supplier',
                    'due_date' => $sup->due_date?->toDateString(),
                    'number' => $sup->number,
                    'date' => $sup->invoice_date,
                    'third_party' => $sup->supplier?->name ?? 'Fournisseur',
                    'customer_id' => null,
                    'pos_label' => 'Économat',
                    'service_label' => 'Facture fournisseur',
                    'total' => (int) $sup->amount_ttc,
                    'source_type' => SupplierInvoice::class,
                    'source_id' => (int) $sup->id,
                ]);
            }
        }

        $activeEntries = $this->activeEntriesMap($docs);

        return $docs
            ->sortByDesc(fn (array $d) => [$d['date']?->timestamp ?? 0, $d['source_id']])
            ->values()
            ->map(function (array $doc) use ($activeEntries) {
                $key = $doc['source_type'].'|'.$doc['source_id'];
                /** @var ?JournalEntry $entry */
                $entry = $activeEntries[$key] ?? null;

                return [
                    'edition_key' => $doc['edition_key'],
                    'kind' => $doc['kind'] ?? 'client',
                    'due_date' => $doc['due_date'] ?? null,
                    'number' => $doc['number'],
                    'date' => $doc['date']?->format('Y-m-d') ?? now()->toDateString(),
                    'date_fr' => $doc['date']?->format('d/m/Y') ?? '—',
                    'third_party' => $doc['third_party'],
                    'customer_id' => $doc['customer_id'],
                    'pos_label' => $doc['pos_label'],
                    'service_label' => $doc['service_label'],
                    'total' => $doc['total'],
                    'entry_id' => $entry?->id,
                    'entry_number' => $entry?->number(),
                    'entry_status' => $entry ? ($entry->isDraft() ? 'draft' : 'posted') : 'none',
                ];
            });
    }

    /**
     * Résout une facture client et prépare les lignes comptables suggérées.
     *
     * @return array<string, mixed>|null
     */
    public function resolveForLedger(string $editionKey): ?array
    {
        if (ctype_digit($editionKey)) {
            $invoice = Invoice::query()->with(['customer', 'booking', 'items'])->find((int) $editionKey);
            if (! $invoice) {
                return null;
            }

            $isMini = $invoice->isComplementaire();
            $schema = $isMini ? 'manual_minibar_invoice' : LedgerPostingService::SCHEMA_INVOICE;
            $lodgingTax = $isMini ? 0 : (int) $invoice->tourist_tax_amount;
            $total = (int) $invoice->total_amount;
            $taxBase = max(0, $total - $lodgingTax);
            $vat = (int) ($invoice->tax_amount ?: $this->taxation->breakdown($taxBase)->vat);
            $ht = max(0, $taxBase - $vat);

            $lines = [
                [
                    'account' => Account::CLIENTS,
                    'label' => "Facture {$invoice->invoice_number}",
                    'auxiliary_id' => $invoice->customer_id,
                    'center' => '',
                    'debit_fcfa' => $this->fcfaValue($total),
                    'credit_fcfa' => 0,
                ],
                [
                    'account' => $isMini ? Account::REVENUE_MINIBAR : Account::REVENUE_ACCOMMODATION,
                    'label' => $isMini ? 'Vente mini-bar HT' : 'Prestation hébergement HT',
                    'auxiliary_id' => null,
                    'center' => JournalEntryLine::CENTER_ACCOMMODATION,
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue($ht),
                ],
            ];
            if ($vat > 0) {
                $lines[] = [
                    'account' => Account::VAT_COLLECTED,
                    'label' => 'TVA collectée',
                    'auxiliary_id' => null,
                    'center' => '',
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue($vat),
                ];
            }
            if ($lodgingTax > 0) {
                $lines[] = [
                    'account' => Account::TOURIST_TAX,
                    'label' => 'Taxe de séjour',
                    'auxiliary_id' => null,
                    'center' => '',
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue($lodgingTax),
                ];
            }

            return $this->pack(
                editionKey: (string) $invoice->id,
                model: $invoice,
                schema: $schema,
                number: $invoice->invoice_number,
                date: $invoice->invoice_date?->toDateString() ?? now()->toDateString(),
                thirdParty: $invoice->customer?->full_name ?? 'Client',
                customerId: $invoice->customer_id,
                journalCode: Journal::SALES,
                label: ($isMini ? 'Mini-bar' : 'Hébergement').' — facture '.$invoice->invoice_number,
                total: $total,
                lines: $lines,
            );
        }

        if (str_starts_with($editionKey, 'rec-')) {
            $sale = ReceptionSale::query()->with(['customer', 'booking'])->find((int) substr($editionKey, 4));
            if (! $sale) {
                return null;
            }
            $customerId = $sale->customer_id ?? $sale->booking?->customer_id;

            return $this->packPosSale(
                editionKey: $editionKey,
                model: $sale,
                schema: LedgerPostingService::SCHEMA_RECEPTION_SALE,
                number: $sale->sale_number ?: ('H-#'.$sale->id),
                date: ($sale->paid_at ?? $sale->created_at)?->toDateString() ?? now()->toDateString(),
                thirdParty: $sale->customer?->full_name ?: ($sale->customer_name ?: 'Client réception'),
                customerId: $customerId,
                ttc: (int) $sale->total_amount,
                vat: (int) $sale->tax_amount,
                method: $sale->payment_method,
                revenueAccount: Account::REVENUE_ACCOMMODATION,
                center: JournalEntryLine::CENTER_ACCOMMODATION,
                labelPrefix: 'POS Réception',
            );
        }

        if (str_starts_with($editionKey, 'res-')) {
            $ord = RestaurantCustomerOrder::query()->with('booking')->find((int) substr($editionKey, 4));
            if (! $ord) {
                return null;
            }
            $ttc = (int) ($ord->amount_paid ?: $ord->total_amount);

            return $this->packPosSale(
                editionKey: $editionKey,
                model: $ord,
                schema: LedgerPostingService::SCHEMA_RESTAURANT_SALE,
                number: $ord->invoice_number ?: ('RES-#'.$ord->id),
                date: ($ord->paid_at ?? $ord->placed_at ?? $ord->created_at)?->toDateString() ?? now()->toDateString(),
                thirdParty: $ord->customer_name ?: ($ord->table_number ? "Table {$ord->table_number}" : 'Client restaurant'),
                customerId: $ord->booking?->customer_id,
                ttc: $ttc,
                vat: $this->taxation->breakdown($ttc)->vat,
                method: $ord->payment_method,
                revenueAccount: Account::REVENUE_RESTAURANT,
                center: JournalEntryLine::CENTER_RESTAURANT,
                labelPrefix: 'Restaurant',
            );
        }

        if (str_starts_with($editionKey, 'buf-')) {
            $buf = RestaurantBuffetEntry::query()->with('booking')->find((int) substr($editionKey, 4));
            if (! $buf) {
                return null;
            }
            $ttc = (int) $buf->amount;

            return $this->packPosSale(
                editionKey: $editionKey,
                model: $buf,
                schema: LedgerPostingService::SCHEMA_BUFFET_ENTRY,
                number: $buf->invoice_number ?: ('BUF-#'.$buf->id),
                date: $buf->created_at?->toDateString() ?? now()->toDateString(),
                thirdParty: 'Client buffet',
                customerId: $buf->booking?->customer_id,
                ttc: $ttc,
                vat: $this->taxation->breakdown($ttc)->vat,
                method: $buf->payment_method,
                revenueAccount: Account::REVENUE_RESTAURANT,
                center: JournalEntryLine::CENTER_RESTAURANT,
                labelPrefix: 'Buffet',
            );
        }

        if (str_starts_with($editionKey, 'bqt-')) {
            $bqt = RestaurantBanquet::query()->with('customer')->find((int) substr($editionKey, 4));
            if (! $bqt) {
                return null;
            }
            $ttc = (int) $bqt->total_amount;
            $vat = $this->taxation->breakdown($ttc)->vat;
            $ht = max(0, $ttc - $vat);

            $lines = [
                [
                    'account' => Account::CLIENTS,
                    'label' => "Facture banquet {$bqt->reference}",
                    'auxiliary_id' => $bqt->customer_id,
                    'center' => '',
                    'debit_fcfa' => $this->fcfaValue($ttc),
                    'credit_fcfa' => 0,
                ],
                [
                    'account' => Account::REVENUE_RESTAURANT,
                    'label' => 'Prestation banquet HT',
                    'auxiliary_id' => null,
                    'center' => 'conferences',
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue($ht),
                ],
            ];
            if ($vat > 0) {
                $lines[] = [
                    'account' => Account::VAT_COLLECTED,
                    'label' => 'TVA collectée',
                    'auxiliary_id' => null,
                    'center' => '',
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue($vat),
                ];
            }

            return $this->pack(
                editionKey: $editionKey,
                model: $bqt,
                schema: LedgerPostingService::SCHEMA_BANQUET_SALE,
                number: $bqt->reference,
                date: ($bqt->event_date ?? $bqt->created_at)?->toDateString() ?? now()->toDateString(),
                thirdParty: $bqt->client_name ?: ($bqt->customer?->full_name ?? $bqt->title),
                customerId: $bqt->customer_id,
                journalCode: Journal::SALES,
                label: 'Banquet — '.$bqt->reference,
                total: $ttc,
                lines: $lines,
            );
        }

        if (str_starts_with($editionKey, 'shop-')) {
            $shop = ShopOrder::query()->with(['customer', 'booking'])->find((int) substr($editionKey, 5));
            if (! $shop) {
                return null;
            }
            $ttc = (int) $shop->total_amount;

            return $this->packPosSale(
                editionKey: $editionKey,
                model: $shop,
                schema: LedgerPostingService::SCHEMA_SHOP_SALE,
                number: $shop->order_number,
                date: ($shop->paid_at ?? $shop->created_at)?->toDateString() ?? now()->toDateString(),
                thirdParty: $shop->customer?->full_name ?: ($shop->customer_name ?: 'Client boutique'),
                customerId: $shop->customer_id ?? $shop->booking?->customer_id,
                ttc: $ttc,
                vat: (int) ($shop->tax_amount ?: $this->taxation->breakdown($ttc)->vat),
                method: $shop->payment_method,
                revenueAccount: Account::REVENUE_SHOP,
                center: JournalEntryLine::CENTER_SHOP,
                labelPrefix: 'Boutique',
            );
        }

        if (str_starts_with($editionKey, 'sup-')) {
            $sup = SupplierInvoice::query()->with('supplier')->find((int) substr($editionKey, 4));
            if (! $sup) {
                return null;
            }
            $lines = [
                [
                    'account' => $sup->charge_account ?: '601000',
                    'account_kind' => 'general',
                    'label' => $sup->label ?: "Achat {$sup->number}",
                    'auxiliary_type' => null,
                    'auxiliary_id' => null,
                    'center' => JournalEntryLine::CENTER_STORE,
                    'debit_fcfa' => $this->fcfaValue((int) $sup->amount_ht),
                    'credit_fcfa' => 0,
                ],
            ];
            if ((int) $sup->amount_vat > 0) {
                $lines[] = [
                    'account' => Account::VAT_DEDUCTIBLE,
                    'account_kind' => 'general',
                    'label' => 'TVA récupérable',
                    'auxiliary_type' => null,
                    'auxiliary_id' => null,
                    'center' => '',
                    'debit_fcfa' => $this->fcfaValue((int) $sup->amount_vat),
                    'credit_fcfa' => 0,
                ];
            }
            $lines[] = [
                'account' => Account::SUPPLIERS,
                'account_kind' => 'tiers',
                'label' => "Facture {$sup->number}",
                'auxiliary_type' => $sup->supplier_id ? Supplier::class : null,
                'auxiliary_id' => $sup->supplier_id,
                'center' => '',
                'debit_fcfa' => 0,
                'credit_fcfa' => $this->fcfaValue((int) $sup->net_payable),
            ];
            if ((int) $sup->withholding_amount > 0) {
                $lines[] = [
                    'account' => Account::WITHHOLDING,
                    'account_kind' => 'general',
                    'label' => 'Retenue à la source',
                    'auxiliary_type' => null,
                    'auxiliary_id' => null,
                    'center' => '',
                    'debit_fcfa' => 0,
                    'credit_fcfa' => $this->fcfaValue((int) $sup->withholding_amount),
                ];
            }

            return $this->pack(
                editionKey: $editionKey,
                model: $sup,
                schema: LedgerPostingService::SCHEMA_SUPPLIER_INVOICE,
                number: $sup->number,
                date: $sup->invoice_date?->toDateString() ?? now()->toDateString(),
                thirdParty: $sup->supplier?->name ?? 'Fournisseur',
                customerId: null,
                journalCode: Journal::PURCHASES,
                label: ($sup->supplier?->name ?? 'Fournisseur').' — '.$sup->number,
                total: (int) $sup->amount_ttc,
                lines: $lines,
                dueDate: $sup->due_date?->toDateString(),
            );
        }

        return null;
    }

    /**
     * Retourne les infos de lien édition pour une écriture rattachée à une facture.
     *
     * @return array{edition_key: string, number: string, service_label: string, route_type: string}|null
     */
    public function editionLinkForEntry(JournalEntry $entry): ?array
    {
        if (! $entry->source_type || ! $entry->source_id) {
            return null;
        }

        return match ($entry->source_type) {
            Invoice::class => ($inv = Invoice::find($entry->source_id)) ? [
                'edition_key' => (string) $inv->id,
                'number' => $inv->invoice_number,
                'service_label' => $inv->isComplementaire() ? 'Mini-bar' : 'Hébergement',
                'route_type' => 'clients',
            ] : null,
            ReceptionSale::class => ($sale = ReceptionSale::find($entry->source_id)) ? [
                'edition_key' => 'rec-'.$sale->id,
                'number' => $sale->sale_number ?: ('H-#'.$sale->id),
                'service_label' => 'POS Réception',
                'route_type' => 'clients',
            ] : null,
            RestaurantCustomerOrder::class => ($ord = RestaurantCustomerOrder::find($entry->source_id)) ? [
                'edition_key' => 'res-'.$ord->id,
                'number' => $ord->invoice_number ?: ('RES-#'.$ord->id),
                'service_label' => 'Restaurant',
                'route_type' => 'clients',
            ] : null,
            RestaurantBuffetEntry::class => ($buf = RestaurantBuffetEntry::find($entry->source_id)) ? [
                'edition_key' => 'buf-'.$buf->id,
                'number' => $buf->invoice_number ?: ('BUF-#'.$buf->id),
                'service_label' => 'Buffet',
                'route_type' => 'clients',
            ] : null,
            RestaurantBanquet::class => ($bqt = RestaurantBanquet::find($entry->source_id)) ? [
                'edition_key' => 'bqt-'.$bqt->id,
                'number' => $bqt->reference,
                'service_label' => 'Banquet',
                'route_type' => 'clients',
            ] : null,
            ShopOrder::class => ($shop = ShopOrder::find($entry->source_id)) ? [
                'edition_key' => 'shop-'.$shop->id,
                'number' => $shop->order_number,
                'service_label' => 'Boutique',
                'route_type' => 'clients',
            ] : null,
            SupplierInvoice::class => ($sup = SupplierInvoice::find($entry->source_id)) ? [
                'edition_key' => 'sup-'.$sup->id,
                'number' => $sup->number,
                'service_label' => 'Facture fournisseur',
                'route_type' => 'fournisseurs',
            ] : null,
            default => null,
        };
    }

    /**
     * Retrouve l'écriture active (non extournée) pour une facture client, ou la dernière extournée.
     */
    public function activeEntryForSource(string $sourceType, int $sourceId): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereNull('reversed_by_id')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Calcule un schéma unique libre si la source a déjà une écriture (ex: après extourne).
     */
    public function availableSchemaForSource(Model $source, string $preferredSchema): string
    {
        $exists = JournalEntry::query()
            ->where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->where('schema', $preferredSchema)
            ->exists();

        if (! $exists) {
            return $preferredSchema;
        }

        $seq = 1;
        while (JournalEntry::query()
            ->where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->where('schema', self::MANUAL_CORRECTION_PREFIX.$seq)
            ->exists()) {
            $seq++;
        }

        return self::MANUAL_CORRECTION_PREFIX.$seq;
    }

    /**
     * @return array<string, mixed>
     */
    private function packPosSale(
        string $editionKey,
        Model $model,
        string $schema,
        string $number,
        string $date,
        string $thirdParty,
        ?int $customerId,
        int $ttc,
        int $vat,
        ?string $method,
        string $revenueAccount,
        string $center,
        string $labelPrefix,
    ): array {
        $auFolio = $method === 'room_charge';
        $debitAccount = $auFolio ? Account::CLIENTS : $this->treasuryAccount($method);
        $ht = max(0, $ttc - $vat);

        $lines = [
            [
                'account' => $debitAccount,
                'label' => $auFolio ? "Facture {$number} (portée au folio)" : "Règlement {$number}",
                'auxiliary_id' => $auFolio ? $customerId : null,
                'center' => '',
                'debit_fcfa' => $this->fcfaValue($ttc),
                'credit_fcfa' => 0,
            ],
            [
                'account' => $revenueAccount,
                'label' => "{$labelPrefix} HT",
                'auxiliary_id' => null,
                'center' => $center,
                'debit_fcfa' => 0,
                'credit_fcfa' => $this->fcfaValue($ht),
            ],
        ];

        if ($vat > 0) {
            $lines[] = [
                'account' => Account::VAT_COLLECTED,
                'label' => 'TVA collectée',
                'auxiliary_id' => null,
                'center' => '',
                'debit_fcfa' => 0,
                'credit_fcfa' => $this->fcfaValue($vat),
            ];
        }

        $journalCode = $auFolio
            ? Journal::SALES
            : ($debitAccount === Account::CASH ? Journal::CASH : Journal::BANK);

        return $this->pack(
            editionKey: $editionKey,
            model: $model,
            schema: $schema,
            number: $number,
            date: $date,
            thirdParty: $thirdParty,
            customerId: $customerId,
            journalCode: $journalCode,
            label: "{$labelPrefix} — {$number}",
            total: $ttc,
            lines: $lines,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function pack(
        string $editionKey,
        Model $model,
        string $schema,
        string $number,
        string $date,
        string $thirdParty,
        ?int $customerId,
        string $journalCode,
        string $label,
        int $total,
        array $lines,
        ?string $dueDate = null,
    ): array {
        return [
            'edition_key' => $editionKey,
            'model' => $model,
            'source_type' => $model::class,
            'source_id' => (int) $model->getKey(),
            'canonical_schema' => $schema,
            'number' => $number,
            'date' => $date,
            'due_date' => $dueDate,
            'third_party' => $thirdParty,
            'customer_id' => $customerId,
            'journal_code' => $journalCode,
            'label' => $label,
            'total_ttc' => $total,
            'lines' => $lines,
        ];
    }

    private function treasuryAccount(?string $method): string
    {
        return match ($method) {
            'cash', null => Account::CASH,
            'orange_money', 'mtn_momo', 'mobile_money' => '531000',
            'bank_transfer', 'transfer', 'check', 'stripe', 'card' => Account::BANK,
            default => Account::CASH,
        };
    }

    private function fcfaValue(int $centimes): int|float
    {
        return $centimes % 100 === 0 ? intdiv($centimes, 100) : round($centimes / 100, 2);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $docs
     * @return array<string, JournalEntry>
     */
    private function activeEntriesMap(Collection $docs): array
    {
        $byType = $docs->groupBy('source_type');
        $map = [];

        foreach ($byType as $type => $items) {
            $ids = $items->pluck('source_id')->unique()->values()->all();
            if ($ids === []) {
                continue;
            }
            $entries = JournalEntry::query()
                ->where('source_type', $type)
                ->whereIn('source_id', $ids)
                ->whereNull('reversed_by_id')
                ->orderBy('id')
                ->get(['id', 'source_type', 'source_id', 'posted_at']);

            foreach ($entries as $e) {
                $map[$e->source_type.'|'.$e->source_id] = $e;
            }
        }

        return $map;
    }
}
