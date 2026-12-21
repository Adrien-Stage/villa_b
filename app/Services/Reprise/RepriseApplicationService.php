<?php

namespace App\Services\Reprise;

use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\RecoveryArchive;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Models\User;
use App\Services\PermissionResolver;
use App\Support\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orchestrateur transactionnel de validation, arbitrage de conflits
 * et application idempotente des pièces de reprise.
 */
class RepriseApplicationService
{
    public function __construct(
        private readonly ReprisePreviewService $preview,
        private readonly RepriseHebergementApplier $hebergement,
        private readonly RepriseStocksAchatsApplier $stocksAchats,
        private readonly RepriseFinancePosApplier $financePos,
        private readonly PermissionResolver $droits,
    ) {}

    public function resolveConflict(RecoveryItem $item, string $resolution, User $actor, ?string $notes = null): RecoveryItem
    {
        $this->assertCanTouchService($actor, $item->service);

        return DB::transaction(function () use ($item, $resolution, $actor, $notes): RecoveryItem {
            $locked = RecoveryItem::lockForUpdate()->findOrFail($item->id);
            if (! in_array($locked->status, [RecoveryItem::STATUS_CONFLICT, RecoveryItem::STATUS_MATCHED_EXISTING], true)) {
                throw new InvalidArgumentException("La pièce #{$locked->id} n'est pas en conflit ou rapprochée.");
            }

            if ($resolution === 'cancel') {
                $locked->update([
                    'status' => RecoveryItem::STATUS_CANCELLED,
                    'validation_errors' => null,
                    'resolution_note' => $notes ? trim($notes) : 'Écarté lors de l\'arbitrage',
                ]);
            } elseif ($resolution === 'keep_draft') {
                $locked->update([
                    'status' => RecoveryItem::STATUS_DRAFT,
                    'validation_errors' => null,
                    'resolution_note' => $notes ? trim($notes) : 'Maintenu manuellement en brouillon',
                ]);
            } else {
                throw new InvalidArgumentException("Résolution inconnue : {$resolution}");
            }

            AuditLog::record(
                $actor->id,
                'reprise_conflict',
                "Arbitrage de conflit ({$resolution}) sur {$locked->external_reference}",
                'reprise',
                ['recovery_item_id' => $locked->id, 'resolution' => $resolution, 'notes' => $notes]
            );

            return $locked->fresh();
        });
    }

    public function validateItem(RecoveryItem $item, User $actor): RecoveryItem
    {
        $this->assertCanTouchService($actor, $item->service);

        return DB::transaction(function () use ($item, $actor): RecoveryItem {
            $locked = RecoveryItem::lockForUpdate()->findOrFail($item->id);
            if ($locked->status === RecoveryItem::STATUS_APPLIED) {
                return $locked;
            }
            if (! in_array($locked->status, [RecoveryItem::STATUS_DRAFT, RecoveryItem::STATUS_READY], true)) {
                throw new InvalidArgumentException("Impossible de valider une pièce au statut « {$locked->statusLabel()} ».");
            }

            $inspection = $this->preview->inspectItem($locked);
            if ($inspection['errors'] !== []) {
                $locked->update([
                    'validation_errors' => $inspection['errors'],
                    'preview_impact' => ['summary' => $inspection['summary'], 'warnings' => $inspection['warnings']],
                ]);
                throw new InvalidArgumentException(implode(' ', $inspection['errors']));
            }

            $locked->update([
                'status' => RecoveryItem::STATUS_READY,
                'accounting_date' => $inspection['closures']['regularization_date'] ?? $locked->business_date?->toDateString(),
                'validation_errors' => null,
                'preview_impact' => [
                    'summary' => $inspection['summary'],
                    'warnings' => $inspection['warnings'],
                    'closures' => $inspection['closures'],
                ],
                'validated_by' => $actor->id,
                'validated_at' => now(),
            ]);

            AuditLog::record(
                $actor->id,
                'reprise_validate',
                "Validation de la pièce de reprise {$locked->external_reference}",
                'reprise',
                ['recovery_item_id' => $locked->id, 'document_type' => $locked->document_type]
            );

            return $locked->fresh();
        });
    }

    public function applyItem(RecoveryItem $item, User $actor): RecoveryItem
    {
        $this->assertCanApply($actor, $item);

        return DB::transaction(function () use ($item, $actor): RecoveryItem {
            $locked = RecoveryItem::lockForUpdate()->findOrFail($item->id);

            // Idempotence stricte : une ré-exécution ne duplique jamais l'objet cible.
            if ($locked->status === RecoveryItem::STATUS_APPLIED) {
                return $locked;
            }
            if ($locked->status !== RecoveryItem::STATUS_READY) {
                throw new InvalidArgumentException(
                    "La pièce {$locked->external_reference} doit être prête (« Prêt à appliquer ») avant intégration."
                );
            }

            $target = match ($locked->document_type) {
                RecoveryItem::DOC_FUTURE_BOOKING,
                RecoveryItem::DOC_OPEN_STAY,
                RecoveryItem::DOC_STAY_CHECKIN,
                RecoveryItem::DOC_STAY_CHECKOUT,
                RecoveryItem::DOC_STAY_PAYMENT,
                RecoveryItem::DOC_HOUSEKEEPING_TASK => $this->hebergement->apply($locked, $actor),

                RecoveryItem::DOC_OPENING_STOCK,
                RecoveryItem::DOC_STOCK_MOVEMENT,
                RecoveryItem::DOC_PARTIAL_PO,
                RecoveryItem::DOC_GOODS_RECEIPT => $this->stocksAchats->apply($locked, $actor),

                RecoveryItem::DOC_RESTAURANT_TICKET,
                RecoveryItem::DOC_SHOP_SALE,
                RecoveryItem::DOC_CLIENT_INVOICE,
                RecoveryItem::DOC_SUPPLIER_DEBT,
                RecoveryItem::DOC_CUTOVER_BALANCE => $this->financePos->apply($locked, $actor),

                RecoveryItem::DOC_HISTORICAL_ARCHIVE => $this->applyArchive($locked, $actor),

                default => throw new InvalidArgumentException("Type de pièce inconnu : {$locked->document_type}"),
            };

            $locked->update([
                'status' => $locked->document_type === RecoveryItem::DOC_HISTORICAL_ARCHIVE
                    ? RecoveryItem::STATUS_ARCHIVED
                    : RecoveryItem::STATUS_APPLIED,
                'target_model_type' => $target['target_type'],
                'target_model_id' => $target['target_id'],
                'applied_by' => $actor->id,
                'applied_at' => now(),
            ]);

            $this->refreshCaseStatus($locked->recoveryCase);

            AuditLog::record(
                $actor->id,
                'reprise_apply',
                "Intégration de la pièce {$locked->external_reference} → {$target['target_type']}#{$target['target_id']}",
                'reprise',
                [
                    'recovery_item_id' => $locked->id,
                    'target_model_type' => $target['target_type'],
                    'target_model_id' => $target['target_id'],
                    'amount_cents' => $locked->amount_cents,
                ]
            );

            return $locked->fresh();
        });
    }

    /**
     * Applique en lot les pièces validées (y compris regroupement équilibré des à-nouveaux).
     *
     * @return array{applied: int, errors: list<string>}
     */
    public function applyValidatedBatch(RecoveryCase $case, User $actor): array
    {
        $ready = $case->items()
            ->where('status', RecoveryItem::STATUS_READY)
            ->orderBy('id')
            ->get();

        $applied = 0;
        $errors = [];

        $cutoverBatch = $ready->filter(fn (RecoveryItem $i) => $i->document_type === RecoveryItem::DOC_CUTOVER_BALANCE
            && empty($i->payload['lines'])
            && empty($i->payload['counterpart_account']));

        if ($cutoverBatch->isNotEmpty()) {
            try {
                $this->assertCanApply($actor, $cutoverBatch->first());
                DB::transaction(function () use ($cutoverBatch, $case, $actor, &$applied): void {
                    $entry = $this->financePos->applyCutoverBatch($cutoverBatch->values()->all(), $actor);
                    foreach ($cutoverBatch as $ci) {
                        $ci->update([
                            'status' => RecoveryItem::STATUS_APPLIED,
                            'target_model_type' => JournalEntry::class,
                            'target_model_id' => $entry->id,
                            'applied_by' => $actor->id,
                            'applied_at' => now(),
                        ]);
                        $applied++;
                    }
                    AuditLog::record(
                        $actor->id,
                        'reprise_apply',
                        "Intégration du lot d'à-nouveaux {$case->reference} → JournalEntry#{$entry->id}",
                        'reprise',
                        ['recovery_case_id' => $case->id, 'journal_entry_id' => $entry->id, 'count' => $cutoverBatch->count()]
                    );
                });
            } catch (\Throwable $e) {
                $errors[] = 'Lot à-nouveaux de bascule : '.$e->getMessage();
            }
        }

        foreach ($ready as $item) {
            if ($cutoverBatch->contains('id', $item->id)) {
                continue;
            }
            try {
                $this->applyItem($item, $actor);
                $applied++;
            } catch (\Throwable $e) {
                $errors[] = "{$item->external_reference} : {$e->getMessage()}";
            }
        }

        $this->refreshCaseStatus($case);

        return ['applied' => $applied, 'errors' => $errors];
    }

    public function cancelItem(RecoveryItem $item, User $actor): RecoveryItem
    {
        $this->assertCanTouchService($actor, $item->service);

        if ($item->status === RecoveryItem::STATUS_APPLIED) {
            throw new InvalidArgumentException('Une pièce déjà appliquée en base ne peut plus être annulée ici.');
        }

        $item->update(['status' => RecoveryItem::STATUS_CANCELLED]);

        AuditLog::record(
            $actor->id,
            'reprise_cancel',
            "Annulation de la pièce de reprise {$item->external_reference}",
            'reprise',
            ['recovery_item_id' => $item->id]
        );

        return $item;
    }

    /** @return array{target_type: string, target_id: int} */
    private function applyArchive(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $archive = RecoveryArchive::create([
            'recovery_case_id' => $item->recovery_case_id,
            'recovery_item_id' => $item->id,
            'source_origin' => $item->source_origin,
            'document_type' => $payload['archive_type'] ?? 'facture_close',
            'external_number' => $item->external_reference,
            'document_date' => ($item->business_date ?? today())->toDateString(),
            'third_party_name' => $payload['third_party_name'] ?? null,
            'total_cents' => $item->amount_cents,
            'paid_cents' => $item->amount_cents,
            'payment_status' => 'paid',
            'lines_summary' => ! empty($payload['summary']) ? [$payload['summary']] : null,
            'raw_payload' => $payload,
            'archived_by' => $actor->id,
        ]);

        return ['target_type' => RecoveryArchive::class, 'target_id' => $archive->id];
    }

    private function refreshCaseStatus(RecoveryCase $case): void
    {
        $activeCount = $case->items()->where('status', '!=', RecoveryItem::STATUS_CANCELLED)->count();
        if ($activeCount === 0 || $case->status === RecoveryCase::STATUS_CLOSED) {
            return;
        }
        $appliedCount = $case->items()->whereIn('status', [RecoveryItem::STATUS_APPLIED, RecoveryItem::STATUS_ARCHIVED])->count();
        if ($appliedCount > 0 && $appliedCount === $activeCount) {
            $case->update(['status' => RecoveryCase::STATUS_RECONCILED]);
        } elseif ($appliedCount > 0) {
            $case->update(['status' => RecoveryCase::STATUS_IN_PROGRESS]);
        }
    }

    private function assertCanApply(User $actor, RecoveryItem $item): void
    {
        $this->assertCanTouchService($actor, $item->service);

        if ($item->requiresFinancialApproval() && ! $this->droits->allows($actor, 'reprise.pieces.appliquer_financier')) {
            throw new AuthorizationException(
                'Seuls la comptabilité et le responsable financier peuvent appliquer une pièce monétaire, une régularisation de caisse ou des à-nouveaux.'
            );
        }

        if (! $item->requiresFinancialApproval() && ! $this->droits->allows($actor, 'reprise.pieces.appliquer')) {
            throw new AuthorizationException("Vous n'avez pas le droit d'appliquer cette pièce de reprise.");
        }
    }

    private function assertCanTouchService(User $actor, string $service): void
    {
        if ($actor->exerce([
            'manager',
            PermissionCatalog::RESPONSABLE_FINANCIER,
            'accountant',
        ])) {
            return;
        }

        $allowedByRole = match (true) {
            $actor->exerce(['reception_chief']) => ['hebergement', 'archive'],
            $actor->exerce(['restaurant_manager', 'restaurant_chief']) => ['restaurant', 'archive'],
            $actor->exerce(['shop_manager']) => ['boutique', 'archive'],
            $actor->exerce(['housekeeping_leader']) => ['housekeeping', 'archive'],
            $actor->exerce(['econome']) => ['economat', 'archive'],
            $actor->exerce(['purchasing_manager']) => ['achats', 'archive'],
            default => [],
        };

        if (! in_array($service, $allowedByRole, true)) {
            throw new AuthorizationException("Votre rôle ne permet pas de traiter le service « {$service} ».");
        }
    }
}
