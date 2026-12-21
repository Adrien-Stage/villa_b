<?php

namespace App\Services\Reprise;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\FiscalPeriod;
use App\Models\NightAudit;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use Illuminate\Support\Carbon;

/**
 * Aperçu sans écriture opérationnelle (dry-run) et synthèse de rapprochement
 * par service avant application en base.
 */
class ReprisePreviewService
{
    public function __construct(
        private readonly RepriseCaseService $cases,
    ) {}

    /**
     * Analyse toutes les pièces actives du dossier sans toucher aux tables métier.
     *
     * @return array{
     *     by_service: array<string, array<string, mixed>>,
     *     missing_numbers: array<int, array<string, mixed>>,
     *     blocking_count: int,
     *     warning_count: int,
     * }
     */
    public function previewCase(RecoveryCase $case, bool $persistItemDiagnostics = false): array
    {
        $items = $case->items()->where('status', '!=', RecoveryItem::STATUS_CANCELLED)->get();
        $blockingCount = 0;
        $warningCount = 0;

        foreach ($items as $item) {
            if ($item->status === RecoveryItem::STATUS_APPLIED) {
                continue;
            }

            $inspection = $this->inspectItem($item);
            $blockingCount += count($inspection['errors']);
            $warningCount += count($inspection['warnings']);

            if ($persistItemDiagnostics) {
                $item->update([
                    'accounting_date' => $inspection['closures']['regularization_date'] ?? $item->business_date?->toDateString(),
                    'validation_errors' => $inspection['errors'] !== [] ? $inspection['errors'] : null,
                    'preview_impact' => [
                        'summary' => $inspection['summary'],
                        'warnings' => $inspection['warnings'],
                        'closures' => $inspection['closures'],
                    ],
                ]);
            }
        }

        $byService = [];
        foreach (RecoveryCase::SERVICES as $key => $label) {
            $serviceItems = $items->where('service', $key);
            $refCents = $case->reference_totals[$key] ?? null;
            $recoveredCents = (int) $serviceItems->sum('amount_cents');

            $byService[$key] = [
                'label' => $label,
                'total_count' => $serviceItems->count(),
                'draft_count' => $serviceItems->where('status', RecoveryItem::STATUS_DRAFT)->count(),
                'ready_count' => $serviceItems->where('status', RecoveryItem::STATUS_READY)->count(),
                'applied_count' => $serviceItems->where('status', RecoveryItem::STATUS_APPLIED)->count(),
                'conflict_count' => $serviceItems->whereIn('status', [RecoveryItem::STATUS_CONFLICT, RecoveryItem::STATUS_MATCHED_EXISTING])->count(),
                'recovered_cents' => $recoveredCents,
                'reference_cents' => $refCents,
                'variance_cents' => $refCents !== null ? ($recoveredCents - (int) $refCents) : null,
            ];
        }

        $missingNumbers = [];
        foreach ($case->registers()->get() as $register) {
            $gaps = $register->missingNumbers();
            if ($gaps !== []) {
                $missingNumbers[] = [
                    'register_id' => $register->id,
                    'service' => $register->service,
                    'source_name' => $register->source_name,
                    'series_code' => $register->series_code,
                    'gaps' => $gaps,
                ];
            }
        }

        return [
            'by_service' => $byService,
            'missing_numbers' => $missingNumbers,
            'blocking_count' => $blockingCount,
            'warning_count' => $warningCount,
        ];
    }

    /**
     * Contrôle unitaire sans effet de bord sur l'exploitation.
     *
     * @return array{errors: list<string>, warnings: list<string>, summary: string, closures: array<string, mixed>}
     */
    public function inspectItem(RecoveryItem $item): array
    {
        $payload = $item->payload ?? [];
        $errors = [];
        $warnings = [];
        $closures = [];
        $origin = $item->source_origin;

        $bizDate = $item->business_date ?? Carbon::today();
        $isNightClosed = NightAudit::isClosed($bizDate);
        $lockedPeriod = FiscalPeriod::query()
            ->whereDate('starts_on', '<=', $bizDate->toDateString())
            ->whereDate('ends_on', '>=', $bizDate->toDateString())
            ->whereNotNull('locked_at')
            ->exists();

        if ($isNightClosed || $lockedPeriod) {
            $closures['day_closed'] = true;
            $openDate = $this->nextOpenAccountingDate($bizDate);
            $closures['regularization_date'] = $openDate->toDateString();
            $warnings[] = "Journée {$bizDate->toDateString()} clôturée : aucune réouverture ; écriture comptable rattachée au {$openDate->toDateString()} (date de valeur {$bizDate->toDateString()}).";
        }

        if (($payload['payment_method'] ?? null) === 'cash' && $item->cash_handling === RecoveryItem::CASH_OPEN_SESSION) {
            $hasOpenCash = CashRegisterSession::query()->where('status', 'open')->exists();
            if (! $hasOpenCash) {
                $errors[] = 'Aucune session de caisse ouverte actuellement pour rattacher ce paiement en espèces (« Session ouverte »). Utilisez « Fonds déjà remis au tiroir » ou « Régularisation caisse clôturée ».';
            }
        } elseif ($item->cash_handling && ! in_array($item->cash_handling, [RecoveryItem::CASH_NONE, RecoveryItem::CASH_OPEN_SESSION], true)) {
            $warnings[] = 'Espèces non rattachées à une session ouverte ('.$item->cashHandlingLabel().') : le solde théorique de caisse en cours reste intact.';
        }

        $summary = $item->documentTypeLabel();
        switch ($item->document_type) {
            case RecoveryItem::DOC_FUTURE_BOOKING:
            case RecoveryItem::DOC_OPEN_STAY:
            case RecoveryItem::DOC_STAY_CHECKIN:
                $room = $this->cases->resolveRoom($origin, $payload['room_number'] ?? ($payload['room_ref'] ?? null));
                if (! $room) {
                    $errors[] = 'Chambre introuvable (« '.($payload['room_number'] ?? 'non renseignée').' »). Créez une correspondance ou vérifiez le numéro.';
                } elseif (! empty($payload['check_in']) && ! empty($payload['check_out'])) {
                    $in = Carbon::parse($payload['check_in']);
                    $out = Carbon::parse($payload['check_out']);
                    $overlap = Booking::query()
                        ->where('room_id', $room->id)
                        ->whereIn('status', [BookingStatus::CONFIRMED->value, BookingStatus::CHECKED_IN->value])
                        ->whereDate('check_in', '<', $out->toDateString())
                        ->whereDate('check_out', '>', $in->toDateString())
                        ->first();
                    if ($overlap) {
                        $errors[] = "Chevauchement détecté sur chambre {$room->number} avec le dossier {$overlap->booking_number}.";
                    } else {
                        $summary .= " — Chambre {$room->number} ({$in->toDateString()} → {$out->toDateString()})";
                    }
                }
                break;

            case RecoveryItem::DOC_STAY_CHECKOUT:
            case RecoveryItem::DOC_STAY_PAYMENT:
                $booking = ! empty($payload['booking_number'])
                    ? Booking::where('booking_number', trim((string) $payload['booking_number']))->first()
                    : null;
                if (! $booking) {
                    $errors[] = 'Séjour introuvable (« '.($payload['booking_number'] ?? '').' »).';
                } else {
                    $summary .= " — Séjour {$booking->booking_number}";
                }
                break;

            case RecoveryItem::DOC_SHOP_SALE:
                $product = $this->cases->resolveShopProduct($origin, $payload['product_sku_or_name'] ?? null);
                $qty = max(1, (int) ($payload['quantity'] ?? 1));
                if (! $product) {
                    $errors[] = 'Article boutique introuvable (« '.($payload['product_sku_or_name'] ?? '').' »).';
                } elseif ($product->stock_quantity < $qty) {
                    $errors[] = "Stock boutique insuffisant pour {$product->name} ({$product->stock_quantity} disponible, {$qty} demandé).";
                } else {
                    $summary .= " — {$qty} × {$product->name}";
                }
                break;

            case RecoveryItem::DOC_OPENING_STOCK:
            case RecoveryItem::DOC_STOCK_MOVEMENT:
                $stockItem = $this->cases->resolveStockItem($origin, $payload['stock_item_ref_or_name'] ?? null);
                $qty = (float) ($payload['quantity'] ?? 0);
                if (! $stockItem) {
                    $errors[] = 'Article économat introuvable (« '.($payload['stock_item_ref_or_name'] ?? '').' »).';
                } elseif ($item->document_type === RecoveryItem::DOC_OPENING_STOCK && $stockItem->movements()->exists()) {
                    $errors[] = "Stock initial impossible pour {$stockItem->name} : des mouvements existent déjà.";
                } elseif ($item->document_type === RecoveryItem::DOC_STOCK_MOVEMENT
                    && ($payload['direction'] ?? 'out') === 'out'
                    && (float) $stockItem->current_stock < $qty) {
                    $errors[] = "Stock insuffisant pour {$stockItem->name} ({$stockItem->current_stock} dispo, {$qty} demandé).";
                } else {
                    $summary .= " — {$qty} {$stockItem->unit} de {$stockItem->name}";
                }
                break;

            case RecoveryItem::DOC_PARTIAL_PO:
                $supplier = $this->cases->resolveSupplier($origin, $payload['supplier_ref_or_name'] ?? null);
                $stockItem = $this->cases->resolveStockItem($origin, $payload['stock_item_ref_or_name'] ?? null);
                if (! $supplier) {
                    $errors[] = 'Fournisseur introuvable (« '.($payload['supplier_ref_or_name'] ?? '').' »).';
                }
                if (! $stockItem) {
                    $errors[] = 'Article économat introuvable pour le bon partiel.';
                }
                if ($supplier && $stockItem) {
                    $ordered = (float) ($payload['quantity_ordered'] ?? 0);
                    $received = (float) ($payload['quantity_received'] ?? 0);
                    $remaining = max(0.0, $ordered - $received);
                    $summary .= " — {$supplier->name} / reliquat {$remaining} {$stockItem->unit}";
                }
                break;

            case RecoveryItem::DOC_SUPPLIER_DEBT:
                if (! $this->cases->resolveSupplier($origin, $payload['supplier_ref_or_name'] ?? null)) {
                    $errors[] = 'Fournisseur introuvable (« '.($payload['supplier_ref_or_name'] ?? '').' »).';
                }
                break;

            case RecoveryItem::DOC_GOODS_RECEIPT:
                if (! $this->cases->resolveSupplier($origin, $payload['supplier_ref_or_name'] ?? null)) {
                    $errors[] = 'Fournisseur introuvable pour le bon de réception.';
                }
                if (! $this->cases->resolveStockItem($origin, $payload['stock_item_ref_or_name'] ?? null)) {
                    $errors[] = 'Article économat introuvable pour le bon de réception.';
                }
                break;

            case RecoveryItem::DOC_CUTOVER_BALANCE:
                if (empty($payload['lines'])) {
                    $account = $this->cases->resolveAccount($origin, $payload['account_code'] ?? null);
                    if (! $account) {
                        $errors[] = 'Compte comptable introuvable (« '.($payload['account_code'] ?? '').' »).';
                    }
                    $summary .= ' — Compte '.($account?->code ?? ($payload['account_code'] ?? '?'));
                }
                break;

            case RecoveryItem::DOC_HOUSEKEEPING_TASK:
                if (! $this->cases->resolveRoom($origin, $payload['room_number'] ?? null)) {
                    $errors[] = 'Chambre introuvable pour la tâche ménage.';
                }
                break;
        }

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'summary' => $summary,
            'closures' => $closures,
        ];
    }

    public function nextOpenAccountingDate(Carbon $from): Carbon
    {
        $candidate = $from->copy();
        for ($i = 0; $i < 60; $i++) {
            $closed = NightAudit::isClosed($candidate);
            $locked = FiscalPeriod::query()
                ->whereDate('starts_on', '<=', $candidate->toDateString())
                ->whereDate('ends_on', '>=', $candidate->toDateString())
                ->whereNotNull('locked_at')
                ->exists();
            if (! $closed && ! $locked) {
                return $candidate;
            }
            $candidate->addDay();
        }

        return Carbon::today();
    }
}
