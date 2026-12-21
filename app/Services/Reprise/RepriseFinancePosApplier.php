<?php

namespace App\Services\Reprise;

use App\Models\Account;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\FolioItem;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\PointOfSale;
use App\Models\RecoveryItem;
use App\Models\RestaurantCustomerOrder;
use App\Models\RestaurantCustomerOrderItem;
use App\Models\RestaurantMenuItem;
use App\Models\ShopOrder;
use App\Models\ShopOrderItem;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\CheckOutService;
use App\Services\LedgerService;
use App\Services\TaxationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Application des pièces financières, POS (Restaurant / Boutique),
 * factures clients/fournisseurs ouvertes et à-nouveaux de bascule.
 */
class RepriseFinancePosApplier
{
    public function __construct(
        private readonly RepriseCaseService $cases,
        private readonly ReprisePreviewService $preview,
        private readonly LedgerService $ledger,
        private readonly TaxationService $taxation,
        private readonly CheckOutService $checkOutService,
    ) {}

    /** @return array{target_type: string, target_id: int} */
    public function apply(RecoveryItem $item, User $actor): array
    {
        return match ($item->document_type) {
            RecoveryItem::DOC_RESTAURANT_TICKET => $this->applyRestaurantTicket($item, $actor),
            RecoveryItem::DOC_SHOP_SALE => $this->applyShopSale($item, $actor),
            RecoveryItem::DOC_CLIENT_INVOICE => $this->applyClientInvoice($item, $actor),
            RecoveryItem::DOC_SUPPLIER_DEBT => $this->applySupplierDebt($item, $actor),
            RecoveryItem::DOC_CUTOVER_BALANCE => $this->applyCutoverBalance($item, $actor),
            default => throw new InvalidArgumentException("Type finance/POS non supporté : {$item->document_type}"),
        };
    }

    private function applyRestaurantTicket(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $occurredAt = $item->real_occurred_at ?? now();
        $amountCents = $item->amount_cents;
        $paymentStatus = ($payload['payment_status'] ?? 'paid') === 'paid' ? 'paid' : 'unpaid';
        $method = $payload['payment_method'] ?? 'cash';

        $booking = ! empty($payload['booking_number'])
            ? Booking::where('booking_number', trim((string) $payload['booking_number']))->first()
            : null;

        $sessionId = ($paymentStatus === 'paid' && $method === 'cash' && $item->cash_handling === RecoveryItem::CASH_OPEN_SESSION)
            ? CashRegisterSession::query()->where('status', 'open')->value('id')
            : null;

        $posId = PointOfSale::query()->where('is_active', true)->value('id')
            ?? PointOfSale::query()->value('id');

        $folioItem = null;
        if ($booking && $method === 'room_charge') {
            $folioItem = FolioItem::create([
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'type' => FolioItem::TYPE_RESTAURANT,
                'description' => "Restaurant repris — Ticket {$item->external_reference}",
                'quantity' => 1,
                'unit_price' => $amountCents,
                'total_price' => $amountCents,
                'recorded_by' => $actor->id,
                'occurred_at' => $occurredAt,
            ]);
            $this->checkOutService->recalculateTotals($booking);
        }

        $order = RestaurantCustomerOrder::create([
            'source' => 'reprise',
            'created_by' => $actor->id,
            'booking_id' => $booking?->id,
            'folio_item_id' => $folioItem?->id,
            'point_of_sale_id' => $posId,
            'table_number' => $payload['table_number'] ?? 'REPRISE',
            'order_type' => RestaurantCustomerOrder::ORDER_TYPE_STANDARD,
            'customer_name' => $payload['customer_name'] ?? 'Client ticket papier',
            'status' => RestaurantCustomerOrder::STATUS_SERVED,
            'payment_status' => $method === 'room_charge' ? 'paid' : $paymentStatus,
            'payment_method' => $method,
            'total_amount' => $amountCents,
            'amount_paid' => $paymentStatus === 'paid' ? $amountCents : 0,
            'placed_at' => $occurredAt,
            'served_at' => $occurredAt,
            'paid_at' => $paymentStatus === 'paid' ? $occurredAt : null,
            'paid_by' => $paymentStatus === 'paid' ? $actor->id : null,
            'cash_register_session_id' => $sessionId,
            'notes' => $this->repriseNote($item, $payload['notes'] ?? null),
        ]);

        RestaurantCustomerOrderItem::create([
            'restaurant_customer_order_id' => $order->id,
            'menu_item_id' => RestaurantMenuItem::query()->value('id'),
            'item_name' => $payload['items_summary'] ?? 'Prestation restaurant reprise',
            'quantity' => 1,
            'unit_price' => $amountCents,
            'total_price' => $amountCents,
            'station' => RestaurantCustomerOrderItem::STATION_CUISINE,
            'ready_at' => $occurredAt,
        ]);

        // Si journée clôturée et caisse clôturée / régularisation, comptabiliser au prochain jour comptable ouvert
        // avec valueDate = real business_date pour préserver l'audit trail sans rouvrir la clôture.
        if ($paymentStatus === 'paid' && $item->cash_handling === RecoveryItem::CASH_CLOSED_REGULARIZATION && $amountCents > 0) {
            $this->postCashRegularization(
                $item,
                $order,
                Account::REVENUE_RESTAURANT,
                "Régularisation ticket restaurant {$item->external_reference}"
            );
        }

        return ['target_type' => RestaurantCustomerOrder::class, 'target_id' => $order->id];
    }

    private function applyShopSale(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $product = $this->cases->resolveShopProduct($item->source_origin, $payload['product_sku_or_name'] ?? null);
        if (! $product) {
            throw new InvalidArgumentException('Article boutique introuvable.');
        }

        $qty = max(1, (int) ($payload['quantity'] ?? 1));
        if ($product->stock_quantity < $qty) {
            throw new InvalidArgumentException("Stock boutique insuffisant pour {$product->name}.");
        }

        $unitPrice = $this->cents($payload['unit_price_fcfa'] ?? 0) ?: (int) $product->price;
        $totalAmount = $qty * $unitPrice;
        $taxAmount = $this->taxation->breakdown($totalAmount)->vat;
        $occurredAt = $item->real_occurred_at ?? now();
        $method = $payload['payment_method'] ?? 'cash';
        $paymentStatus = ($payload['payment_status'] ?? 'paid') === 'paid' ? 'paid' : 'unpaid';

        $booking = ! empty($payload['booking_number'])
            ? Booking::where('booking_number', trim((string) $payload['booking_number']))->first()
            : null;

        $sessionId = ($paymentStatus === 'paid' && $method === 'cash' && $item->cash_handling === RecoveryItem::CASH_OPEN_SESSION)
            ? CashRegisterSession::query()->where('status', 'open')->value('id')
            : null;

        $orderNumber = ! ShopOrder::where('order_number', $item->external_reference)->exists()
            ? $item->external_reference
            : $item->external_reference.'-'.random_int(10, 99);

        $folioItem = null;
        if ($booking && $method === 'room_charge') {
            $folioItem = FolioItem::create([
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'type' => FolioItem::TYPE_SHOP,
                'description' => "Boutique reprise — {$orderNumber}",
                'quantity' => 1,
                'unit_price' => $totalAmount,
                'total_price' => $totalAmount,
                'recorded_by' => $actor->id,
                'occurred_at' => $occurredAt,
            ]);
            $this->checkOutService->recalculateTotals($booking);
        }

        $order = ShopOrder::create([
            'order_number' => $orderNumber,
            'booking_id' => $booking?->id,
            'folio_item_id' => $folioItem?->id,
            'customer_id' => $booking?->customer_id,
            'customer_name' => $payload['customer_name'] ?? $booking?->customer?->full_name ?? 'Client boutique repris',
            'total_items' => $qty,
            'subtotal' => $totalAmount,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'payment_status' => $method === 'room_charge' ? 'paid' : $paymentStatus,
            'payment_method' => $method,
            'paid_at' => $paymentStatus === 'paid' ? $occurredAt : null,
            'created_by' => $actor->id,
            'cash_register_session_id' => $sessionId,
            'notes' => $this->repriseNote($item, $payload['notes'] ?? null),
        ]);

        ShopOrderItem::create([
            'shop_order_id' => $order->id,
            'shop_product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'item_total' => $totalAmount,
        ]);

        $product->decrement('stock_quantity', $qty);

        if ($paymentStatus === 'paid' && $item->cash_handling === RecoveryItem::CASH_CLOSED_REGULARIZATION && $totalAmount > 0) {
            $this->postCashRegularization(
                $item,
                $order,
                Account::REVENUE_SHOP,
                "Régularisation vente boutique {$order->order_number}"
            );
        }

        return ['target_type' => ShopOrder::class, 'target_id' => $order->id];
    }

    private function applyClientInvoice(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $customer = $this->cases->resolveCustomer(
            $item->source_origin,
            $payload['customer_external_ref'] ?? null,
            $payload['customer_phone_or_email'] ?? null,
            str_contains((string) ($payload['customer_phone_or_email'] ?? ''), '@') ? $payload['customer_phone_or_email'] : null
        );

        if (! $customer) {
            $customer = Customer::create([
                'first_name' => trim((string) ($payload['customer_first_name'] ?? 'Client')),
                'last_name' => trim((string) ($payload['customer_last_name'] ?? 'Repris')),
                'phone' => ! str_contains((string) ($payload['customer_phone_or_email'] ?? ''), '@')
                    ? ($payload['customer_phone_or_email'] ?? null)
                    : null,
                'email' => str_contains((string) ($payload['customer_phone_or_email'] ?? ''), '@')
                    ? $payload['customer_phone_or_email']
                    : null,
            ]);
        }

        $totalCents = $this->cents($payload['total_fcfa'] ?? 0) ?: $item->amount_cents;
        $paidCents = $this->cents($payload['paid_fcfa'] ?? 0);
        $balanceDue = max(0, $totalCents - $paidCents);
        $breakdown = $this->taxation->breakdown($totalCents);

        $number = ! Invoice::where('invoice_number', $item->external_reference)->exists()
            ? $item->external_reference
            : $item->external_reference.'-'.random_int(10, 99);

        $invoice = Invoice::create([
            'kind' => Invoice::KIND_COMPLEMENTAIRE,
            'customer_id' => $customer->id,
            'invoice_number' => $number,
            'invoice_date' => ($item->business_date ?? today())->toDateString(),
            'subtotal' => $breakdown->ht,
            'tax_amount' => $breakdown->vat,
            'total_amount' => $totalCents,
            'paid_amount' => $paidCents,
            'balance_due' => $balanceDue,
            'status' => $balanceDue <= 0 ? 'paid' : 'sent',
            'internal_notes' => $this->repriseNote($item, $payload['notes'] ?? null),
        ]);

        return ['target_type' => Invoice::class, 'target_id' => $invoice->id];
    }

    private function applySupplierDebt(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $supplier = $this->cases->resolveSupplier($item->source_origin, $payload['supplier_ref_or_name'] ?? null);
        if (! $supplier) {
            throw new InvalidArgumentException('Fournisseur introuvable pour la dette fournisseur.');
        }

        $ttc = $this->cents($payload['amount_ttc_fcfa'] ?? 0) ?: $item->amount_cents;
        $breakdown = $this->taxation->breakdown($ttc);
        $invoiceDate = Carbon::parse($item->business_date ?? today());
        $dueDate = ! empty($payload['due_date']) ? Carbon::parse($payload['due_date']) : $invoiceDate->copy()->addDays(30);

        $number = ! SupplierInvoice::where('number', $item->external_reference)->exists()
            ? $item->external_reference
            : $item->external_reference.'-'.random_int(10, 99);

        $si = SupplierInvoice::create([
            'supplier_id' => $supplier->id,
            'number' => $number,
            'invoice_date' => $invoiceDate->toDateString(),
            'due_date' => $dueDate->toDateString(),
            'charge_account' => $payload['charge_account'] ?? '601000',
            'label' => $payload['label'] ?? "Dette fournisseur reprise ({$number})",
            'amount_ttc' => $ttc,
            'amount_ht' => $breakdown->ht,
            'amount_vat' => $breakdown->vat,
            'net_payable' => $ttc,
            'notes' => $this->repriseNote($item, null),
            'created_by' => $actor->id,
        ]);

        if (! empty($payload['post_to_ledger']) && $payload['post_to_ledger'] !== '0') {
            $openDate = $this->preview->nextOpenAccountingDate($invoiceDate);
            $lines = [
                ['account' => $si->charge_account, 'debit' => $si->amount_ht, 'credit' => 0, 'label' => $si->label],
            ];
            if ($si->amount_vat > 0) {
                $lines[] = ['account' => Account::VAT_DEDUCTIBLE, 'debit' => $si->amount_vat, 'credit' => 0, 'label' => 'TVA déductible'];
            }
            $lines[] = [
                'account' => Account::SUPPLIERS,
                'debit' => 0,
                'credit' => $si->net_payable,
                'auxiliary_type' => Supplier::class,
                'auxiliary_id' => $supplier->id,
                'label' => $supplier->name,
            ];
            $entry = $this->ledger->post(
                Journal::PURCHASES,
                $openDate,
                "Reprise dette fournisseur {$si->number}",
                $lines,
                $si,
                'reprise_supplier_debt',
                $si->number,
                true,
                $invoiceDate
            );
            $si->update(['posted_at' => $entry->posted_at]);
        }

        return ['target_type' => SupplierInvoice::class, 'target_id' => $si->id];
    }

    private function applyCutoverBalance(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $cutoverDate = Carbon::parse($item->business_date ?? today());
        $balances = [];

        if (! empty($payload['lines']) && is_array($payload['lines'])) {
            foreach ($payload['lines'] as $line) {
                $aux = null;
                if (! empty($line['auxiliary']) && $line['auxiliary'] instanceof Model) {
                    $aux = $line['auxiliary'];
                } elseif (! empty($line['auxiliary_type']) && ! empty($line['auxiliary_id'])) {
                    $cls = $line['auxiliary_type'];
                    if (class_exists($cls)) {
                        $aux = $cls::find($line['auxiliary_id']);
                    }
                }
                $balances[] = [
                    'account' => $line['account'] ?? $line['account_code'] ?? '',
                    'debit' => (int) ($line['debit'] ?? 0),
                    'credit' => (int) ($line['credit'] ?? 0),
                    'auxiliary' => $aux,
                    'label' => $line['label'] ?? null,
                ];
            }
        } else {
            $debit = $this->cents($payload['debit_fcfa'] ?? 0);
            $credit = $this->cents($payload['credit_fcfa'] ?? 0);
            $account = $this->cases->resolveAccount($item->source_origin, $payload['account_code'] ?? null);
            $counterpart = $this->cases->resolveAccount($item->source_origin, $payload['counterpart_account'] ?? null);
            if (! $account || ! $counterpart) {
                throw new InvalidArgumentException(
                    "Une ligne d'à-nouveau isolée exige un compte valide et un compte de contrepartie (counterpart_account), ou un lot multi-lignes équilibré."
                );
            }

            $auxModel = $this->resolveAuxiliaryModel($item->source_origin, $payload['auxiliary_type'] ?? null, $payload['auxiliary_ref'] ?? null);
            $balances[] = [
                'account' => $account->code,
                'debit' => $debit,
                'credit' => $credit,
                'auxiliary' => $auxModel,
                'label' => $payload['label'] ?? $item->external_reference,
            ];
            $balances[] = [
                'account' => $counterpart->code,
                'debit' => $credit,
                'credit' => $debit,
                'label' => "Contrepartie bascule {$item->external_reference}",
            ];
        }

        $openDate = $this->preview->nextOpenAccountingDate($cutoverDate);
        $entry = $this->ledger->postCutoverBalance(
            $openDate,
            $balances,
            $item,
            $item->external_reference,
            $payload['label'] ?? "À-nouveaux de bascule {$item->external_reference}",
            $openDate->toDateString() !== $cutoverDate->toDateString() ? $cutoverDate : null
        );

        return ['target_type' => JournalEntry::class, 'target_id' => $entry->id];
    }

    /** @param array<int, RecoveryItem> $cutoverItems */
    public function applyCutoverBatch(array $cutoverItems, User $actor): JournalEntry
    {
        if ($cutoverItems === []) {
            throw new InvalidArgumentException('Aucune ligne d’à-nouveau à comptabiliser.');
        }

        $first = $cutoverItems[0];
        $cutoverDate = Carbon::parse($first->business_date ?? today());
        $balances = [];

        foreach ($cutoverItems as $item) {
            $p = $item->payload ?? [];
            $account = $this->cases->resolveAccount($item->source_origin, $p['account_code'] ?? null);
            if (! $account) {
                throw new InvalidArgumentException("Compte introuvable sur la pièce {$item->external_reference}.");
            }
            $auxModel = $this->resolveAuxiliaryModel($item->source_origin, $p['auxiliary_type'] ?? null, $p['auxiliary_ref'] ?? null);
            $balances[] = [
                'account' => $account->code,
                'debit' => $this->cents($p['debit_fcfa'] ?? 0),
                'credit' => $this->cents($p['credit_fcfa'] ?? 0),
                'auxiliary' => $auxModel,
                'label' => $p['label'] ?? $item->external_reference,
            ];
        }

        $openDate = $this->preview->nextOpenAccountingDate($cutoverDate);

        return $this->ledger->postCutoverBalance(
            $openDate,
            $balances,
            $first->recoveryCase,
            $first->recoveryCase->reference.'-ANOV',
            "À-nouveaux de bascule ({$first->recoveryCase->reference})",
            $openDate->toDateString() !== $cutoverDate->toDateString() ? $cutoverDate : null
        );
    }

    private function postCashRegularization(RecoveryItem $item, Model $source, string $revenueAccount, string $label): void
    {
        $realDate = Carbon::parse($item->business_date ?? today());
        $openDate = $this->preview->nextOpenAccountingDate($realDate);
        $breakdown = $this->taxation->breakdown($item->amount_cents);

        $lines = [
            ['account' => Account::CASH, 'debit' => $item->amount_cents, 'credit' => 0, 'label' => $label],
            ['account' => $revenueAccount, 'debit' => 0, 'credit' => $breakdown->ht, 'label' => $label],
        ];
        if ($breakdown->vat > 0) {
            $lines[] = ['account' => Account::VAT_COLLECTED, 'debit' => 0, 'credit' => $breakdown->vat, 'label' => 'TVA collectée régularisation'];
        }

        $this->ledger->post(
            Journal::CASH,
            $openDate,
            $label,
            $lines,
            $source,
            'reprise_cash_regularization',
            $item->external_reference,
            true,
            $realDate
        );
    }

    private function resolveAuxiliaryModel(string $origin, ?string $type, ?string $ref): ?Model
    {
        if (! $type || ! $ref) {
            return null;
        }

        if ($type === 'customer' || $type === Customer::class) {
            return $this->cases->resolveCustomer($origin, $ref, $ref, str_contains($ref, '@') ? $ref : null);
        }

        if ($type === 'supplier' || $type === Supplier::class) {
            return $this->cases->resolveSupplier($origin, $ref);
        }

        return null;
    }

    private function cents(mixed $fcfa): int
    {
        $clean = str_replace([' ', ','], ['', '.'], trim((string) $fcfa));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0;
        }

        return (int) round(((float) $clean) * 100);
    }

    private function repriseNote(RecoveryItem $item, ?string $note): string
    {
        $author = $item->paper_author_name ? " | Auteur papier : {$item->paper_author_name}" : '';

        return trim(($note ? $note.' — ' : '')."Reprise {$item->external_reference}{$author}");
    }
}
