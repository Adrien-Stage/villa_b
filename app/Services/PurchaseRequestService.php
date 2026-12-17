<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestLine;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\PurchaseOrderUpdated;
use App\Notifications\PurchaseRequestUpdated;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Service de gestion du cycle de vie des Demandes d'Achat internes.
 *
 * Le circuit : l'économat ou les achats exprime le besoin ; la demande passe
 * par les achats, le contrôle de gestion, la finance et la direction avant
 * que le responsable des achats ne la convertisse en bons de commande.
 */
class PurchaseRequestService
{
    /** Ceux qui commandent les demandes validées. */
    public const ACHETEURS = ['purchasing_manager'];

    public function __construct(
        private Notifier $notifier,
        private ProcurementApprovalWorkflow $approvalWorkflow
    ) {
    }

    /** La demande nouvelle part à la première étape non encore signée. */
    public function annoncer(PurchaseRequest $request): void
    {
        $notification = new PurchaseRequestUpdated($request, PurchaseRequestUpdated::SOUMISE);
        if ($request->approval_step) {
            $this->notifier->toRoles([$request->approval_step], $notification, $request->requested_by);
        }
    }

    /** Le demandeur apprend la décision et ses ajustements ; le dossier approuvé passe aux achats. */
    private function annoncerDecision(PurchaseRequest $request, User $decideur): void
    {
        $request->loadMissing(['lines.item', 'requestedBy', 'reviewedBy']);
        $etape = $request->status === PurchaseRequest::STATUS_APPROVED
            ? PurchaseRequestUpdated::APPROUVEE
            : PurchaseRequestUpdated::REFUSEE;

        if ($request->requestedBy && (int) $request->requestedBy->id !== (int) $decideur->id) {
            $this->notifier->send($request->requestedBy, new PurchaseRequestUpdated($request, $etape));
        }

        if ($etape === PurchaseRequestUpdated::APPROUVEE) {
            $this->notifier->toRoles(self::ACHETEURS, new PurchaseRequestUpdated($request,
                PurchaseRequestUpdated::A_COMMANDER), $decideur->id);
        }
    }

    /**
     * Crée une nouvelle demande d'achat avec ses lignes chiffrées.
     */
    public function create(array $data, User $user): PurchaseRequest
    {
        $request = DB::transaction(function () use ($data, $user) {
            $request = PurchaseRequest::create([
                'supplier_id'  => !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                'department'   => $data['department'] ?? 'economat',
                'priority'     => $data['priority'] ?? PurchaseRequest::PRIORITY_NORMAL,
                'status'       => PurchaseRequest::STATUS_PENDING,
                'purpose'      => $data['purpose'] ?? null,
                'requested_by' => $user->id,
                'tenant_id'    => $user->tenant_id ?? \App\Models\Tenant::current()?->id,
            ]);

            $totalEstimated = 0;

            foreach ($data['lines'] as $lineData) {
                $item = StockItem::findOrFail($lineData['stock_item_id']);
                $qty = (float) $lineData['quantity_requested'];

                if ($qty <= 0) {
                    continue;
                }

                $unitPrice = $this->prixEstime($item, $request->supplier_id, $lineData['estimated_unit_price'] ?? null);

                $lineTotal = (int) round($qty * $unitPrice);

                PurchaseRequestLine::create([
                    'purchase_request_id'  => $request->id,
                    'stock_item_id'        => $item->id,
                    'quantity_requested'   => $qty,
                    'estimated_unit_price' => $unitPrice,
                    'notes'                => $lineData['notes'] ?? null,
                ]);

                $totalEstimated += $lineTotal;
            }

            $request->update(['total_estimated_amount' => $totalEstimated]);
            $this->approvalWorkflow->initializeRequest($request, $user);

            return $request->fresh('lines.item');
        });

        $this->annoncer($request);

        return $request;
    }

    /**
     * Met à jour une demande d'achat (notamment quantités, articles, motif, priorité).
     */
    public function update(PurchaseRequest $request, array $data, User $user): PurchaseRequest
    {
        if (! $user->exerce(['purchasing_manager'])) {
            throw new RuntimeException('Seul le responsable des achats peut modifier une demande.');
        }

        if (!$request->canBeEdited()) {
            throw new RuntimeException("Cette demande d'achat ne peut plus être modifiée dans son statut actuel.");
        }

        $request->loadMissing('lines.item');
        $avant = $request->lines->mapWithKeys(fn (PurchaseRequestLine $l) => [$l->stock_item_id => [
            'nom' => $l->item?->name ?? 'Article', 'unite' => $l->item?->unit, 'quantite' => $l->quantiteRetenue(),
        ]])->all();

        $request = DB::transaction(function () use ($request, $data) {
            $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : $request->supplier_id;
            $request->update([
                'supplier_id' => $supplierId,
                'department'  => $data['department'] ?? $request->department,
                'priority'    => $data['priority'] ?? $request->priority,
                'purpose'     => $data['purpose'] ?? $request->purpose,
            ]);

            $totalEstimated = 0;
            $keptLineIds = [];

            foreach ($data['lines'] as $lineData) {
                $item = StockItem::findOrFail($lineData['stock_item_id']);
                $qty = (float) $lineData['quantity_requested'];

                if ($qty <= 0) {
                    continue;
                }

                $unitPrice = $this->prixEstime($item, $request->supplier_id, $lineData['estimated_unit_price'] ?? null);

                $lineTotal = (int) round($qty * $unitPrice);

                $lineAttributes = [
                    'stock_item_id'        => $item->id,
                    'quantity_requested'   => $qty,
                    'estimated_unit_price' => $unitPrice,
                    'notes'                => $lineData['notes'] ?? null,
                ];

                if ($request->isApproved()) {
                    $lineAttributes['quantity_approved'] = $qty;
                }

                if (!empty($lineData['id'])) {
                    $line = $request->lines()->where('id', $lineData['id'])->first();
                    if ($line) {
                        $line->update($lineAttributes);
                        $keptLineIds[] = $line->id;
                    } else {
                        $newLine = $request->lines()->create($lineAttributes);
                        $keptLineIds[] = $newLine->id;
                    }
                } else {
                    $newLine = $request->lines()->create($lineAttributes);
                    $keptLineIds[] = $newLine->id;
                }

                $totalEstimated += $lineTotal;
            }

            // Supprimer les lignes non conservées
            $request->lines()->whereNotIn('id', $keptLineIds)->delete();

            $request->update(['total_estimated_amount' => $totalEstimated]);

            return $request->fresh(['lines.item', 'requestedBy', 'reviewedBy']);
        });

        if ($request->approval_status === PurchaseRequest::APPROVAL_IN_PROGRESS) {
            $this->approvalWorkflow->restart($request);
            $request->refresh();
        }

        // Le demandeur apprend ce qui a changé dans sa demande.
        $changements = $this->changements($avant, $request);
        if ($changements !== '' && $request->requestedBy && (int) $request->requestedBy->id !== (int) $user->id) {
            $this->notifier->send($request->requestedBy, new PurchaseRequestUpdated($request,
                PurchaseRequestUpdated::MODIFIEE, $changements, $user->name));
        }

        return $request;
    }

    /**
     * « Riz 50 → 40 kg ; Huile : article retiré ; Sucre : article ajouté (10 kg) » : les lignes
     * qu'une modification a changées.
     *
     * @param  array<int, array{nom: string, unite: ?string, quantite: float}>  $avant
     */
    private function changements(array $avant, PurchaseRequest $request): string
    {
        $qte = fn (float $v) => rtrim(rtrim(number_format($v, 3, ',', ' '), '0'), ',');
        $apres = $request->lines->mapWithKeys(fn (PurchaseRequestLine $l) => [$l->stock_item_id => [
            'nom' => $l->item?->name ?? 'Article', 'unite' => $l->item?->unit, 'quantite' => $l->quantiteRetenue(),
        ]])->all();

        $changements = [];
        foreach ($avant as $article => $ligne) {
            if (! isset($apres[$article])) {
                $changements[] = "{$ligne['nom']} : article retiré";
            } elseif (abs($apres[$article]['quantite'] - $ligne['quantite']) > 0.0005) {
                $changements[] = "{$ligne['nom']} {$qte($ligne['quantite'])} → {$qte($apres[$article]['quantite'])}"
                    . ($ligne['unite'] ? " {$ligne['unite']}" : '');
            }
        }
        foreach ($apres as $article => $ligne) {
            if (! isset($avant[$article])) {
                $changements[] = "{$ligne['nom']} : article ajouté ({$qte($ligne['quantite'])}"
                    . ($ligne['unite'] ? " {$ligne['unite']}" : '') . ')';
            }
        }

        return implode(' ; ', $changements);
    }

    /**
     * Approuve la demande d'achat.
     *
     * L'approbateur peut ajuster la quantité de chaque ligne ($quantites,
     * par identifiant de ligne) ; zéro écarte l'article. La quantité demandée
     * reste écrite à côté : l'économat voit ce qui a changé.
     *
     * @param  array<int|string, int|float|string|null>  $quantites
     */
    public function approve(PurchaseRequest $request, User $reviewer, ?string $notes = null,
        array $quantites = []): PurchaseRequest
    {
        $request = DB::transaction(function () use ($request, $reviewer, $notes, $quantites) {
            $request = PurchaseRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! $request->canBeReviewed()) {
                throw new RuntimeException("Cette demande d'achat ne peut pas être approuvée dans son statut actuel.");
            }

            $this->refuserSaPropreDemande($request, $reviewer);
            if (! $this->approvalWorkflow->canApprove($request, $reviewer)) {
                throw new RuntimeException('Cette validation est réservée au responsable de l’étape en cours.');
            }
            if ($request->approval_step !== 'purchasing_manager' && $quantites !== []) {
                throw new RuntimeException('Seul le responsable des achats peut ajuster les quantités.');
            }

            if ($request->approval_step === 'purchasing_manager') {
                $retenu = 0.0;

                foreach ($request->lines()->get() as $ligne) {
                    $saisie = $quantites[$ligne->id] ?? null;
                    $quantite = ($saisie === null || $saisie === '') ? (float) $ligne->quantity_requested : (float) $saisie;

                    if ($quantite < 0) {
                        throw new RuntimeException('Une quantité approuvée ne peut pas être négative.');
                    }

                    $ligne->update(['quantity_approved' => $quantite]);
                    $retenu += $quantite;
                }

                if ($retenu <= 0) {
                    throw new RuntimeException(
                        "Toutes les quantités sont à zéro : refusez plutôt la demande, avec son motif.");
                }

                $request->recalculateTotal();
            }

            return $this->approvalWorkflow->approve($request, $reviewer, $notes)
                ->load(['lines.item', 'requestedBy', 'reviewedBy']);
        });
        if ($request->status === PurchaseRequest::STATUS_APPROVED) {
            $this->annoncerDecision($request, $reviewer);
        } elseif ($request->approval_step) {
            $next = new PurchaseRequestUpdated($request, PurchaseRequestUpdated::A_VALIDER);
            $this->notifier->toRoles([$request->approval_step], $next, $reviewer->id);
        }

        return $request;
    }

    /**
     * Refuse la demande d'achat avec motif obligatoire.
     */
    public function reject(PurchaseRequest $request, User $reviewer, string $reason): PurchaseRequest
    {
        if (!$request->canBeReviewed()) {
            throw new RuntimeException("Cette demande d'achat ne peut pas être refusée dans son statut actuel.");
        }

        $this->refuserSaPropreDemande($request, $reviewer);
        if (! $this->approvalWorkflow->canApprove($request, $reviewer)) {
            throw new RuntimeException('Cette décision est réservée au responsable de l’étape en cours.');
        }

        $request = $this->approvalWorkflow->reject($request, $reviewer, $reason)
            ->load(['lines.item', 'requestedBy', 'reviewedBy']);
        $this->annoncerDecision($request, $reviewer);

        return $request;
    }

    /**
     * Le demandeur ne décide pas de sa propre demande : approuver la dépense
     * qu'on a soi-même demandée, c'est l'autoriser sans contrôle. Vaut aussi
     * pour le refus, qui reviendrait à la retirer sans trace de décision.
     */
    public static function estSaPropreDemande(PurchaseRequest $request, User $reviewer): bool
    {
        return (int) $request->requested_by === (int) $reviewer->id;
    }

    /**
     * Prix d'une ligne de demande, en centimes : le prix du fournisseur à la
     * livraison — sa dernière livraison réceptionnée, sinon son tarif. Sans
     * l'un ni l'autre, le prix saisi, sinon le dernier prix payé. Jamais une
     * moyenne : le coût moyen pondéré valorise le stock, il ne chiffre pas
     * un achat.
     */
    private function prixEstime(StockItem $item, ?int $supplierId, mixed $saisi): int
    {
        if ($supplierId && ($prix = \App\Support\PrixFournisseurs::prix($item, $supplierId)) !== null) {
            return $prix;
        }

        if (is_numeric($saisi) && (float) $saisi > 0) {
            return (int) round((float) $saisi * 100);
        }

        return max(0, (int) $item->last_purchase_price);
    }

    private function refuserSaPropreDemande(PurchaseRequest $request, User $reviewer): void
    {
        if (self::estSaPropreDemande($request, $reviewer)) {
            throw new RuntimeException(
                "Vous ne pouvez pas décider de votre propre demande d'achat : un autre responsable doit l'examiner.");
        }
    }

    /**
     * Annule la demande d'achat par son demandeur ou l'économe.
     */
    public function cancel(PurchaseRequest $request, User $user): PurchaseRequest
    {
        if (!$request->canBeCancelled()) {
            throw new RuntimeException("Cette demande d'achat ne peut plus être annulée.");
        }

        $request->update([
            'status' => PurchaseRequest::STATUS_CANCELLED,
            'approval_status' => PurchaseRequest::APPROVAL_CANCELLED,
            'approval_step' => null,
        ]);

        return $request->fresh();
    }

    /**
     * Convertit une demande d'achat approuvée en bon(s) de commande fournisseur,
     * aux quantités approuvées ; un article ramené à zéro n'est pas commandé.
     * Groupe les articles par fournisseur (soit par ligne, soit fournisseur global, soit fournisseur habituel).
     *
     * @param  array<int|string, int|string>  $lineSuppliers
     * @return Collection<int, PurchaseOrder>
     */
    public function convertToOrders(PurchaseRequest $request, User $user, ?int $supplierId = null,
        array $lineSuppliers = []): Collection
    {
        if (! $user->exerce(['purchasing_manager'])) {
            throw new RuntimeException('Seul le responsable des achats peut générer les bons de commande.');
        }

        return DB::transaction(function () use ($request, $user, $supplierId, $lineSuppliers) {
            $request = PurchaseRequest::query()->lockForUpdate()->findOrFail($request->id);
            if (! $request->canBeConverted()) {
                throw new RuntimeException("Seule une demande d'achat approuvée peut être convertie en bon de commande.");
            }

            $request->loadMissing('lines.item.supplier');
            $createdOrders = collect();
            $aCommander = $request->lines->filter(fn (PurchaseRequestLine $l) => $l->quantiteRetenue() > 0);

            if ($aCommander->isEmpty()) {
                throw new RuntimeException("Aucun article avec une quantité positive à commander.");
            }

            $supplierId = $supplierId ?: $request->supplier_id;

            // Si des fournisseurs précis par ligne sont spécifiés
            if (!empty($lineSuppliers)) {
                $linesBySupplier = $aCommander->groupBy(function (PurchaseRequestLine $l) use ($lineSuppliers,
                    $supplierId) {
                    if (!empty($lineSuppliers[$l->id])) {
                        return (int) $lineSuppliers[$l->id];
                    }
                    if ($supplierId) {
                        return (int) $supplierId;
                    }
                    return (int) ($l->item?->supplier_id ?? 0);
                });
            } elseif ($supplierId) {
                // Si un fournisseur précis a été imposé pour tous les articles
                $linesBySupplier = collect([(int) $supplierId => $aCommander]);
            } else {
                // Groupement automatique par fournisseur habituel de l'article
                $linesBySupplier = $aCommander->groupBy(fn (PurchaseRequestLine $l) => (int) ($l->item?->supplier_id
                    ?? 0));
            }

            foreach ($linesBySupplier as $supId => $lines) {
                $supplier = $supId > 0 ? Supplier::find($supId) : null;
                if (!$supplier) {
                    // S'il n'y a pas de fournisseur habituel, prendre le premier fournisseur actif ou fournisseur par défaut
                    $supplier = Supplier::active()->first();
                }

                if (!$supplier) {
                    throw new RuntimeException("Aucun fournisseur disponible pour convertir cette commande.");
                }

                $order = $this->createOrderFromLines($request, $supplier, $lines, $user);
                if ($order->approval_step) {
                    $this->notifier->toRoles([$order->approval_step], new PurchaseOrderUpdated($order), $user->id);
                }
                $createdOrders->push($order);
            }

            $request->update([
                'status' => PurchaseRequest::STATUS_CONVERTED,
            ]);

            return $createdOrders;
        });
    }

    /**
     * Crée un PurchaseOrder pour un fournisseur et un lot de lignes.
     */
    private function createOrderFromLines(PurchaseRequest $request, Supplier $supplier, Collection $lines,
        User $user): PurchaseOrder
    {
        $order = PurchaseOrder::create([
            'supplier_id'         => $supplier->id,
            'purchase_request_id' => $request->id,
            'status'              => PurchaseOrder::STATUS_DRAFT,
            'approval_status'     => PurchaseOrder::APPROVAL_IN_PROGRESS,
            'approval_step'       => 'purchasing_manager',
            'approval_round'      => 1,
            'notes'               => "Généré automatiquement depuis la demande d'achat {$request->number} (" . $request
                ->departmentLabel() . ")",
            'created_by'          => $user->id,
            // Le responsable des achats signe le bon qu'il émet.
            'issuer_signature'    => $user->signatureName(),
            'tenant_id'           => $user->tenant_id ?? \App\Models\Tenant::current()?->id,
        ]);
        $this->approvalWorkflow->initializeOrder($order, $user);

        foreach ($lines as $reqLine) {
            PurchaseOrderLine::create([
                'purchase_order_id' => $order->id,
                'stock_item_id'     => $reqLine->stock_item_id,
                'quantity_ordered'  => $reqLine->quantiteRetenue(),
                // Le prix du fournisseur qui reçoit le bon, sinon celui de la demande.
                'unit_price'        => ($reqLine->item ? \App\Support\PrixFournisseurs::prix($reqLine->item, $supplier
                    ->id) : null) ?? $reqLine->estimated_unit_price, // en centimes
            ]);
        }

        $order->recalculateTotal();

        return $order;
    }
}
