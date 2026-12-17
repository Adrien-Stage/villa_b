<?php

namespace App\Services;

use App\Models\ProcurementApproval;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProcurementApprovalWorkflow
{
    public const REQUEST_STEPS = [
        'purchasing_manager' => 'Responsable des Achats (RA)',
        'controller' => 'Contrôleur de gestion',
        'finance_manager' => 'Responsable Administratif et Financier (RAF)',
        'manager' => 'Directeur Général (DG)',
    ];

    public const ORDER_STEPS = [
        'purchasing_manager' => 'Responsable des Achats (RA)',
        'finance_manager' => 'Responsable Administratif et Financier (RAF)',
        'manager' => 'Directeur Général (DG)',
    ];

    public function initializeRequest(PurchaseRequest $request, User $issuer): void
    {
        $request->update([
            'approval_status' => PurchaseRequest::APPROVAL_IN_PROGRESS,
            'approval_step' => 'purchasing_manager',
            'approval_round' => 1,
        ]);

        if ($issuer->exerce(['purchasing_manager'])) {
            $this->record($request, 'purchasing_manager', $issuer, null);
            $request->update(['approval_step' => 'controller']);
        }
    }

    public function initializeOrder(PurchaseOrder $order, User $issuer): void
    {
        $order->update([
            'approval_status' => PurchaseOrder::APPROVAL_IN_PROGRESS,
            'approval_step' => 'purchasing_manager',
            'approval_round' => 1,
        ]);

        if ($issuer->exerce(['purchasing_manager'])) {
            $this->record($order, 'purchasing_manager', $issuer, null);
            $order->update(['approval_step' => 'finance_manager']);
        }
    }

    public function restart(PurchaseRequest|PurchaseOrder $document): void
    {
        $document->update([
            'approval_status' => $document::APPROVAL_IN_PROGRESS,
            'approval_step' => 'purchasing_manager',
            'approval_round' => $document->approval_round + 1,
        ]);
    }

    public function canApprove(PurchaseRequest|PurchaseOrder $document, User $user): bool
    {
        $steps = $this->stepsFor($document);
        $step = $document->approval_step;

        return $document->approval_status === $document::APPROVAL_IN_PROGRESS
            && is_string($step)
            && isset($steps[$step])
            && $user->exerce([$step])
            && ! ($document instanceof PurchaseRequest && (int) $document->requested_by === (int) $user->id);
    }

    public function approve(PurchaseRequest|PurchaseOrder $document, User $user, ?string $note = null): Model
    {
        return $this->decide($document, $user, $note, ProcurementApproval::DECISION_APPROVED);
    }

    public function reject(PurchaseRequest $request, User $user, string $reason): PurchaseRequest
    {
        return $this->decide($request, $user, $reason, ProcurementApproval::DECISION_REJECTED);
    }

    private function decide(
        PurchaseRequest|PurchaseOrder $document,
        User $user,
        ?string $note,
        string $decision
    ): Model {
        return DB::transaction(function () use ($document, $user, $note, $decision) {
            $locked = $document::query()->lockForUpdate()->findOrFail($document->id);

            if (! $this->canApprove($locked, $user)) {
                throw new RuntimeException('Cette validation ne vous est pas attribuée ou a déjà été traitée.');
            }

            $step = $locked->approval_step;
            $this->record($locked, $step, $user, $note, $decision);

            if ($decision === ProcurementApproval::DECISION_REJECTED) {
                $locked->update([
                    'approval_status' => $locked::APPROVAL_REJECTED,
                    'approval_step' => null,
                ]);

                if ($locked instanceof PurchaseRequest) {
                    $locked->update([
                        'status' => PurchaseRequest::STATUS_REJECTED,
                        'rejection_reason' => $note,
                        'reviewed_by' => $user->id,
                        'reviewed_at' => now(),
                        'review_notes' => $note,
                    ]);
                }

                return $locked->fresh();
            }

            $steps = array_keys($this->stepsFor($locked));
            $currentIndex = array_search($step, $steps, true);
            $nextStep = $steps[$currentIndex + 1] ?? null;

            $locked->update([
                'approval_status' => $nextStep ? $locked::APPROVAL_IN_PROGRESS : $locked::APPROVAL_VALIDATED,
                'approval_step' => $nextStep,
            ]);

            if (! $nextStep && $locked instanceof PurchaseRequest) {
                $locked->update([
                    'status' => PurchaseRequest::STATUS_APPROVED,
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                    'review_notes' => $note,
                ]);
            }

            return $locked->fresh();
        });
    }

    private function record(
        PurchaseRequest|PurchaseOrder $document,
        string $step,
        User $user,
        ?string $note,
        string $decision = ProcurementApproval::DECISION_APPROVED
    ): void {
        $document->approvals()->create([
            'approval_round' => $document->approval_round,
            'step' => $step,
            'decision' => $decision,
            'note' => $note,
            'approver_id' => $user->id,
            'signed_name' => $user->signatureName(),
            'acted_at' => now(),
        ]);
    }

    private function stepsFor(PurchaseRequest|PurchaseOrder $document): array
    {
        return $document instanceof PurchaseRequest ? self::REQUEST_STEPS : self::ORDER_STEPS;
    }
}
