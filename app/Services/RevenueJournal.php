<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PointOfSale;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des encaissements : ce qui est entré sur la période, avec le détail
 * ligne par ligne (facture, client, point de vente, modes de règlement éclatés)
 * et la synthèse agrégée par point de vente et par mode.
 *
 * Ce qui est compté, et une seule fois :
 *   - les règlements enregistrés (payments, hors portefeuille partenaire) ;
 *   - les ventes de réception sans règlement rattaché (payment_id nul) ;
 *   - les commandes restaurant et ventes boutique soldées sur place ;
 *   - les encaissements directs de banquets et d'entrées buffet (hors report séjour).
 */
class RevenueJournal
{
    public const BUCKET_CASH = 'cash';

    public const BUCKET_MTN = 'mtn_momo';

    public const BUCKET_ORANGE = 'orange_money';

    public const BUCKET_CARD = 'card';

    public const BUCKET_TRANSFER = 'bank_transfer';

    public const BUCKET_OTHER = 'other';

    /**
     * @return array{
     *     lignes: list<array{point_de_vente: string, code: string, mode: string, montant: int}>,
     *     par_point_de_vente: array<string, int>,
     *     par_mode: array<string, int>,
     *     par_bucket: array<string, int>,
     *     encaissements: list<array{
     *         paid_at: ?string,
     *         point_of_sale_id: int,
     *         point_de_vente: string,
     *         pos_code: string,
     *         source_type: string,
     *         source_id: int,
     *         invoice_ref: ?string,
     *         edition_key: ?string,
     *         is_pending_invoice: bool,
     *         client: string,
     *         raw_mode: string,
     *         bucket: string,
     *         montant: int
     *     }>,
     *     has_other_bucket: bool,
     *     total: int
     * }
     */
    public function forPeriod(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        $points = Schema::hasTable('points_of_sale')
            ? PointOfSale::orderBy('sort_order')->get()->keyBy('id')
            : collect();

        $encaissements = [];
        $brut = [];
        $parBucket = [
            self::BUCKET_CASH => 0,
            self::BUCKET_MTN => 0,
            self::BUCKET_ORANGE => 0,
            self::BUCKET_CARD => 0,
            self::BUCKET_TRANSFER => 0,
            self::BUCKET_OTHER => 0,
        ];

        $rows = array_merge(
            $this->collectPayments($debut, $fin),
            $this->collectReceptionSales($debut, $fin),
            $this->collectRestaurantOrders($debut, $fin),
            $this->collectShopOrders($debut, $fin),
            $this->collectBanquetPayments($debut, $fin, $points),
            $this->collectBuffetEntries($debut, $fin),
        );

        foreach ($rows as $row) {
            $montant = (int) $row['montant'];
            if ($montant === 0) {
                continue;
            }

            $pointId = (int) $row['point_of_sale_id'];
            $point = $points[$pointId] ?? null;
            $nomPoint = $pointId === -1 ? 'Dépôts partenaires' : ($point?->name ?? 'Non rattaché');
            $codePoint = $point?->code ?? '—';

            $rawMode = (string) ($row['raw_mode'] ?: 'inconnu');
            $bucket = self::bucketFor($rawMode);

            $cle = $pointId.'|'.$rawMode;
            $brut[$cle] = ($brut[$cle] ?? 0) + $montant;
            $parBucket[$bucket] = ($parBucket[$bucket] ?? 0) + $montant;

            $encaissements[] = [
                'paid_at' => $row['paid_at'],
                'point_of_sale_id' => $pointId,
                'point_de_vente' => $nomPoint,
                'pos_code' => $codePoint,
                'source_type' => $row['source_type'],
                'source_id' => (int) $row['source_id'],
                'invoice_ref' => $row['invoice_ref'],
                'edition_key' => $row['edition_key'],
                'is_pending_invoice' => (bool) $row['is_pending_invoice'],
                'client' => $row['client'],
                'raw_mode' => $rawMode,
                'bucket' => $bucket,
                'montant' => $montant,
            ];
        }

        usort($encaissements, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['paid_at'] ?? ''), (string) ($a['paid_at'] ?? ''));

            return $cmp !== 0 ? $cmp : ($b['source_id'] <=> $a['source_id']);
        });

        $lignes = [];
        $parPoint = [];
        $parMode = [];
        $total = 0;

        foreach ($brut as $cle => $montant) {
            [$pointId, $mode] = explode('|', $cle, 2);
            $point = $points[(int) $pointId] ?? null;

            $nom = (int) $pointId === -1 ? 'Dépôts partenaires' : ($point?->name ?? 'Non rattaché');
            $code = $point?->code ?? '—';

            $lignes[] = ['point_de_vente' => $nom, 'code' => $code, 'mode' => $mode, 'montant' => $montant];

            $parPoint[$nom] = ($parPoint[$nom] ?? 0) + $montant;
            $parMode[$mode] = ($parMode[$mode] ?? 0) + $montant;
            $total += $montant;
        }

        usort($lignes, static fn (array $a, array $b): int => [$a['point_de_vente'],
            $a['mode']] <=> [$b['point_de_vente'], $b['mode']]);

        return [
            'lignes' => $lignes,
            'par_point_de_vente' => $parPoint,
            'par_mode' => $parMode,
            'par_bucket' => $parBucket,
            'encaissements' => $encaissements,
            'has_other_bucket' => ($parBucket[self::BUCKET_OTHER] ?? 0) !== 0,
            'total' => $total,
        ];
    }

    public static function bucketFor(?string $mode): string
    {
        return match (strtolower(trim((string) $mode))) {
            'cash' => self::BUCKET_CASH,
            'mtn_momo', 'mtn_money' => self::BUCKET_MTN,
            'orange_money' => self::BUCKET_ORANGE,
            'card', 'stripe' => self::BUCKET_CARD,
            'bank_transfer', 'transfer', 'check' => self::BUCKET_TRANSFER,
            default => self::BUCKET_OTHER,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectPayments(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        if (! Schema::hasTable('payments') || ! Schema::hasColumn('payments', 'point_of_sale_id')) {
            return [];
        }

        $rows = DB::table('payments')
            ->whereBetween('paid_at', [$debut, $fin])
            ->where('status', 'completed')
            ->where(fn ($f) => $f->where('method', '!=', 'partner_wallet')->orWhereNull('method'))
            ->get([
                'id', 'point_of_sale_id', 'booking_id', 'invoice_id', 'customer_id',
                'partner_organization_id', 'purpose', 'amount', 'method', 'reference', 'paid_at',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $directInvoiceIds = $rows->pluck('invoice_id')->filter()->unique()->values()->all();
        $bookingIds = $rows->pluck('booking_id')->filter()->unique()->values()->all();
        $customerIds = $rows->pluck('customer_id')->filter()->unique()->values()->all();
        $partnerIds = $rows->pluck('partner_organization_id')->filter()->unique()->values()->all();

        $directInvoices = ($directInvoiceIds !== [] && Schema::hasTable('invoices'))
            ? DB::table('invoices')->whereIn('id', $directInvoiceIds)->get(['id', 'invoice_number'])->keyBy('id')
            : collect();

        $bookingInvoices = ($bookingIds !== [] && Schema::hasTable('invoices'))
            ? DB::table('invoices')
                ->whereIn('booking_id', $bookingIds)
                ->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', Invoice::KIND_COMPLEMENTAIRE))
                ->orderBy('id')
                ->get(['id', 'booking_id', 'invoice_number'])
                ->keyBy('booking_id')
            : collect();

        $bookings = ($bookingIds !== [] && Schema::hasTable('bookings'))
            ? DB::table('bookings')->whereIn('id', $bookingIds)->get(['id', 'customer_id', 'booking_number'])->keyBy('id')
            : collect();

        $bookingCustIds = $bookings->pluck('customer_id')->filter()->all();
        $allCustIds = array_values(array_unique(array_merge($customerIds, $bookingCustIds)));

        $customers = ($allCustIds !== [] && Schema::hasTable('customers'))
            ? DB::table('customers')->whereIn('id', $allCustIds)->get(['id', 'first_name', 'last_name'])->keyBy('id')
            : collect();

        $partners = ($partnerIds !== [] && Schema::hasTable('partner_organizations'))
            ? DB::table('partner_organizations')->whereIn('id', $partnerIds)->get(['id', 'name'])->keyBy('id')
            : collect();

        $out = [];
        foreach ($rows as $row) {
            $pointId = ($row->purpose ?? null) === 'partner_deposit'
                ? -1
                : (int) ($row->point_of_sale_id ?? 0);

            $invoice = null;
            if ($row->invoice_id && isset($directInvoices[$row->invoice_id])) {
                $invoice = $directInvoices[$row->invoice_id];
            } elseif ($row->booking_id && isset($bookingInvoices[$row->booking_id])) {
                $invoice = $bookingInvoices[$row->booking_id];
            }

            $custId = $row->customer_id ?: ($bookings[$row->booking_id]->customer_id ?? null);
            $cust = $custId && isset($customers[$custId]) ? $customers[$custId] : null;
            $partner = $row->partner_organization_id && isset($partners[$row->partner_organization_id])
                ? $partners[$row->partner_organization_id]
                : null;

            $clientName = $cust
                ? trim(($cust->first_name ?? '').' '.($cust->last_name ?? ''))
                : ($partner?->name ?? 'Client hébergement');

            $isPartnerDeposit = ($row->purpose ?? null) === 'partner_deposit';
            $isPendingInvoice = ! $isPartnerDeposit && $invoice === null;

            $out[] = [
                'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => $pointId,
                'source_type' => 'payment',
                'source_id' => $row->id,
                'invoice_ref' => $invoice
                    ? $invoice->invoice_number
                    : ($isPartnerDeposit ? ($row->reference ?: 'Dépôt partenaire') : null),
                'edition_key' => $invoice ? (string) $invoice->id : null,
                'is_pending_invoice' => $isPendingInvoice,
                'client' => $clientName ?: 'Client',
                'raw_mode' => $row->method ?: 'inconnu',
                'montant' => (int) $row->amount,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectReceptionSales(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        if (! Schema::hasTable('reception_sales') || ! Schema::hasColumn('reception_sales', 'point_of_sale_id')) {
            return [];
        }

        $rows = DB::table('reception_sales')
            ->whereNull('payment_id')
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$debut, $fin])
            ->get(['id', 'point_of_sale_id', 'sale_number', 'customer_name', 'total_amount', 'payment_method', 'paid_at']);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => (int) ($row->point_of_sale_id ?? 0),
                'source_type' => 'reception_sale',
                'source_id' => $row->id,
                'invoice_ref' => $row->sale_number ?: ('H-#'.$row->id),
                'edition_key' => 'rec-'.$row->id,
                'is_pending_invoice' => false,
                'client' => $row->customer_name ?: 'Client de passage',
                'raw_mode' => $row->payment_method ?: 'inconnu',
                'montant' => (int) $row->total_amount,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectRestaurantOrders(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        if (! Schema::hasTable('restaurant_customer_orders') || ! Schema::hasColumn('restaurant_customer_orders', 'point_of_sale_id')) {
            return [];
        }

        $hasInvCol = Schema::hasColumn('restaurant_customer_orders', 'invoice_number');
        $cols = ['id', 'point_of_sale_id', 'table_number', 'customer_name', 'amount_paid', 'payment_method', 'paid_at'];
        if ($hasInvCol) {
            $cols[] = 'invoice_number';
        }

        $rows = DB::table('restaurant_customer_orders')
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$debut, $fin])
            ->get($cols);

        $out = [];
        foreach ($rows as $row) {
            $ref = ($hasInvCol && ! empty($row->invoice_number))
                ? $row->invoice_number
                : ('RES-#'.$row->id);
            $client = $row->customer_name
                ?: ($row->table_number ? "Table {$row->table_number}" : 'Client restaurant');

            $out[] = [
                'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => (int) ($row->point_of_sale_id ?? 0),
                'source_type' => 'restaurant_order',
                'source_id' => $row->id,
                'invoice_ref' => $ref,
                'edition_key' => 'res-'.$row->id,
                'is_pending_invoice' => false,
                'client' => $client,
                'raw_mode' => $row->payment_method ?: 'inconnu',
                'montant' => (int) $row->amount_paid,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectShopOrders(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        if (! Schema::hasTable('shop_orders') || ! Schema::hasColumn('shop_orders', 'point_of_sale_id')) {
            return [];
        }

        $rows = DB::table('shop_orders')
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$debut, $fin])
            ->get(['id', 'point_of_sale_id', 'order_number', 'customer_name', 'total_amount', 'payment_method', 'paid_at']);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => (int) ($row->point_of_sale_id ?? 0),
                'source_type' => 'shop_order',
                'source_id' => $row->id,
                'invoice_ref' => $row->order_number ?: ('BTQ-#'.$row->id),
                'edition_key' => 'shop-'.$row->id,
                'is_pending_invoice' => false,
                'client' => $row->customer_name ?: 'Client boutique',
                'raw_mode' => $row->payment_method ?: 'inconnu',
                'montant' => (int) $row->total_amount,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectBanquetPayments(DateTimeInterface $debut, DateTimeInterface $fin, $points): array
    {
        if (! Schema::hasTable('restaurant_banquet_payments') || ! Schema::hasTable('restaurant_banquets')) {
            return [];
        }

        $banquetPos = $points->firstWhere('kind', PointOfSale::KIND_BANQUET);

        $rows = DB::table('restaurant_banquet_payments as bp')
            ->join('restaurant_banquets as b', 'b.id', '=', 'bp.restaurant_banquet_id')
            ->whereBetween('bp.paid_at', [$debut, $fin])
            ->get([
                'bp.id', 'bp.restaurant_banquet_id', 'bp.amount', 'bp.payment_method', 'bp.paid_at',
                'b.point_of_sale_id', 'b.reference as banquet_ref', 'b.client_name', 'b.title',
            ]);

        $out = [];
        foreach ($rows as $row) {
            $posId = $banquetPos?->id ?? (int) ($row->point_of_sale_id ?? 0);

            $out[] = [
                'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => $posId,
                'source_type' => 'banquet_payment',
                'source_id' => $row->id,
                'invoice_ref' => $row->banquet_ref ?: ('B-#'.$row->restaurant_banquet_id),
                'edition_key' => 'bqt-'.$row->restaurant_banquet_id,
                'is_pending_invoice' => false,
                'client' => $row->client_name ?: ($row->title ?: 'Client banquet'),
                'raw_mode' => $row->payment_method ?: 'inconnu',
                'montant' => (int) $row->amount,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectBuffetEntries(DateTimeInterface $debut, DateTimeInterface $fin): array
    {
        if (! Schema::hasTable('restaurant_buffet_entries')) {
            return [];
        }

        $hasInvCol = Schema::hasColumn('restaurant_buffet_entries', 'invoice_number');
        $cols = ['id', 'point_of_sale_id', 'amount', 'payment_method', 'created_at'];
        if ($hasInvCol) {
            $cols[] = 'invoice_number';
        }

        $rows = DB::table('restaurant_buffet_entries')
            ->whereBetween('created_at', [$debut, $fin])
            ->where('payment_method', '!=', 'room_charge')
            ->where('amount', '>', 0)
            ->get($cols);

        $out = [];
        foreach ($rows as $row) {
            $ref = ($hasInvCol && ! empty($row->invoice_number))
                ? $row->invoice_number
                : ('BUF-#'.$row->id);

            $out[] = [
                'paid_at' => $row->created_at ? Carbon::parse($row->created_at)->format('Y-m-d H:i:s') : null,
                'point_of_sale_id' => (int) ($row->point_of_sale_id ?? 0),
                'source_type' => 'buffet_entry',
                'source_id' => $row->id,
                'invoice_ref' => $ref,
                'edition_key' => 'buf-'.$row->id,
                'is_pending_invoice' => false,
                'client' => 'Client buffet',
                'raw_mode' => $row->payment_method ?: 'inconnu',
                'montant' => (int) $row->amount,
            ];
        }

        return $out;
    }
}
