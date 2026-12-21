<?php

namespace App\Services\Reprise;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\RecoveryItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use InvalidArgumentException;

/**
 * Application des pièces de reprise Économat & Achats.
 */
class RepriseStocksAchatsApplier
{
    public function __construct(
        private readonly RepriseCaseService $cases,
        private readonly StockService $stocks,
    ) {}

    /** @return array{target_type: string, target_id: int} */
    public function apply(RecoveryItem $item, User $actor): array
    {
        return match ($item->document_type) {
            RecoveryItem::DOC_OPENING_STOCK => $this->applyOpeningStock($item),
            RecoveryItem::DOC_STOCK_MOVEMENT => $this->applyStockMovement($item),
            RecoveryItem::DOC_PARTIAL_PO => $this->applyPartialPurchaseOrder($item, $actor),
            RecoveryItem::DOC_GOODS_RECEIPT => $this->applyGoodsReceipt($item, $actor),
            default => throw new InvalidArgumentException("Type stocks/achats non supporté : {$item->document_type}"),
        };
    }

    private function applyOpeningStock(RecoveryItem $item): array
    {
        $payload = $item->payload ?? [];
        $stockItem = $this->requireStockItem($item->source_origin, $payload['stock_item_ref_or_name'] ?? null);
        $qty = (float) ($payload['quantity'] ?? 0);
        $unitCostCents = $this->cents($payload['unit_cost_fcfa'] ?? 0);

        $movement = $this->stocks->recordOpening(
            $stockItem,
            $qty,
            $unitCostCents,
            $payload['notes'] ?? "Stock initial repris ({$item->external_reference})",
            null,
            $item->real_occurred_at
        );

        return ['target_type' => StockMovement::class, 'target_id' => $movement->id];
    }

    private function applyStockMovement(RecoveryItem $item): array
    {
        $payload = $item->payload ?? [];
        $stockItem = $this->requireStockItem($item->source_origin, $payload['stock_item_ref_or_name'] ?? null);
        $qty = (float) ($payload['quantity'] ?? 0);
        $direction = strtolower((string) ($payload['direction'] ?? 'out'));
        $reason = ($payload['reason'] ?? 'Mouvement pendant indisponibilité')." ({$item->external_reference})";

        if ($direction === 'in') {
            $unitCost = $this->cents($payload['unit_cost_fcfa'] ?? 0) ?: (int) $stockItem->average_cost;
            $movement = $this->stocks->recordIn(
                $stockItem,
                $qty,
                max(1, $unitCost),
                StockMovement::SOURCE_MANUAL,
                null,
                $reason,
                null,
                null,
                $item->real_occurred_at
            );
        } else {
            $movement = $this->stocks->recordOut(
                $stockItem,
                $qty,
                StockMovement::SOURCE_MANUAL,
                null,
                $reason,
                null,
                $item->real_occurred_at,
                false
            );
        }

        return ['target_type' => StockMovement::class, 'target_id' => $movement->id];
    }

    private function applyPartialPurchaseOrder(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $supplier = $this->requireSupplier($item->source_origin, $payload['supplier_ref_or_name'] ?? null);
        $stockItem = $this->requireStockItem($item->source_origin, $payload['stock_item_ref_or_name'] ?? null);

        $ordered = (float) ($payload['quantity_ordered'] ?? 0);
        $received = (float) ($payload['quantity_received'] ?? 0);
        $unitPriceCents = $this->cents($payload['unit_price_fcfa'] ?? 0);
        if ($ordered <= 0 || $received < 0 || $received > $ordered) {
            throw new InvalidArgumentException('Quantités commandées / déjà reçues invalides pour le bon partiel.');
        }

        $number = ! PurchaseOrder::where('number', $item->external_reference)->exists()
            ? $item->external_reference
            : $item->external_reference.'-'.random_int(10, 99);

        $status = $received > 0 && $received < $ordered
            ? PurchaseOrder::STATUS_PARTIALLY_RECEIVED
            : ($received >= $ordered ? PurchaseOrder::STATUS_RECEIVED : PurchaseOrder::STATUS_SENT);

        $po = PurchaseOrder::create([
            'number' => $number,
            'supplier_id' => $supplier->id,
            'status' => $status,
            'sent_at' => $item->real_occurred_at ?? now(),
            'total_amount' => (int) round($ordered * $unitPriceCents),
            'notes' => "Bon repris partiellement livré ({$item->external_reference})".(! empty($payload['notes']) ? ' — '.$payload['notes'] : ''),
            'created_by' => $actor->id,
        ]);

        PurchaseOrderLine::create([
            'purchase_order_id' => $po->id,
            'stock_item_id' => $stockItem->id,
            'quantity_ordered' => $ordered,
            'quantity_received' => $received,
            'unit_price' => $unitPriceCents,
        ]);

        return ['target_type' => PurchaseOrder::class, 'target_id' => $po->id];
    }

    private function applyGoodsReceipt(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $supplier = $this->requireSupplier($item->source_origin, $payload['supplier_ref_or_name'] ?? null);
        $stockItem = $this->requireStockItem($item->source_origin, $payload['stock_item_ref_or_name'] ?? null);

        $qty = (float) ($payload['quantity'] ?? $payload['quantity_accepted'] ?? 0);
        $unitCostCents = $this->cents($payload['unit_cost_fcfa'] ?? 0) ?: (int) $stockItem->average_cost;
        $totalCost = (int) round($qty * $unitCostCents);
        $receivedAt = $item->real_occurred_at ?? now();

        $receipt = GoodsReceipt::create([
            'number' => ! GoodsReceipt::where('number', $item->external_reference)->exists()
                ? $item->external_reference
                : 'BR-REC-'.random_int(1000, 9999),
            'supplier_id' => $supplier->id,
            'delivery_note_number' => $payload['delivery_note_number'] ?? $item->external_reference,
            'received_at' => $receivedAt,
            'status' => GoodsReceipt::STATUS_RECEIVED,
            'delivery_type' => GoodsReceipt::DELIVERY_COMPLETE,
            'total_amount' => $totalCost,
            'notes' => $payload['notes'] ?? "Réception reprise ({$item->external_reference})",
            'received_by' => $actor->id,
        ]);

        $line = GoodsReceiptLine::create([
            'goods_receipt_id' => $receipt->id,
            'stock_item_id' => $stockItem->id,
            'quantity_ordered' => $qty,
            'quantity_delivered' => $qty,
            'quantity_accepted' => $qty,
            'quantity_rejected' => 0,
            'unit_cost' => $unitCostCents,
            'total_cost' => $totalCost,
        ]);

        $this->stocks->recordIn(
            $stockItem,
            $qty,
            max(1, $unitCostCents),
            StockMovement::SOURCE_GOODS_RECEIPT,
            $receipt->id,
            "Réception reprise {$receipt->number}",
            null,
            $line->id,
            $receivedAt
        );

        return ['target_type' => GoodsReceipt::class, 'target_id' => $receipt->id];
    }

    private function requireStockItem(string $origin, ?string $ref): StockItem
    {
        $item = $this->cases->resolveStockItem($origin, $ref);
        if (! $item) {
            throw new InvalidArgumentException("Article économat introuvable : {$ref}");
        }

        return $item;
    }

    private function requireSupplier(string $origin, ?string $ref)
    {
        $supplier = $this->cases->resolveSupplier($origin, $ref);
        if (! $supplier) {
            throw new InvalidArgumentException("Fournisseur introuvable : {$ref}");
        }

        return $supplier;
    }

    private function cents(mixed $fcfa): int
    {
        $clean = str_replace([' ', ','], ['', '.'], trim((string) $fcfa));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0;
        }

        return (int) round(((float) $clean) * 100);
    }
}
