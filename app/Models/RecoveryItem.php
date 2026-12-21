<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Pièce individuelle à prévisualiser, rapprocher puis appliquer dans Wetchah App.
 * Montants stockés en centimes entiers FCFA (zéro flottant).
 */
class RecoveryItem extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_READY = 'ready';

    public const STATUS_MATCHED_EXISTING = 'matched_existing';

    public const STATUS_CONFLICT = 'conflict';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Brouillon / À corriger',
        self::STATUS_READY => 'Prêt à appliquer',
        self::STATUS_MATCHED_EXISTING => 'Rapproché existant',
        self::STATUS_CONFLICT => 'Conflit à arbitrer',
        self::STATUS_APPLIED => 'Appliqué',
        self::STATUS_ARCHIVED => 'Archivé (consultation)',
        self::STATUS_CANCELLED => 'Annulé / Manquant',
    ];

    // Types de pièces : Migration (P1), Panne (P1) et Archive historique (P2)
    public const DOC_FUTURE_BOOKING = 'future_booking';

    public const DOC_OPEN_STAY = 'open_stay';

    public const DOC_CLIENT_INVOICE = 'client_invoice';

    public const DOC_OPENING_STOCK = 'opening_stock';

    public const DOC_PARTIAL_PO = 'partial_purchase_order';

    public const DOC_SUPPLIER_DEBT = 'supplier_debt';

    public const DOC_CUTOVER_BALANCE = 'cutover_opening_balance';

    public const DOC_STAY_CHECKIN = 'stay_checkin';

    public const DOC_STAY_CHECKOUT = 'stay_checkout';

    public const DOC_STAY_PAYMENT = 'stay_payment';

    public const DOC_RESTAURANT_TICKET = 'restaurant_ticket';

    public const DOC_SHOP_SALE = 'shop_sale';

    public const DOC_STOCK_MOVEMENT = 'stock_movement';

    public const DOC_GOODS_RECEIPT = 'goods_receipt';

    public const DOC_HOUSEKEEPING_TASK = 'housekeeping_task';

    public const DOC_HISTORICAL_ARCHIVE = 'historical_archive';

    public const DOCUMENT_TYPES = [
        self::DOC_FUTURE_BOOKING => 'Réservation future (Migration)',
        self::DOC_OPEN_STAY => 'Séjour en cours & acompte (Migration)',
        self::DOC_CLIENT_INVOICE => 'Facture client à solder (Migration)',
        self::DOC_OPENING_STOCK => 'Stock initial valorisé (Migration)',
        self::DOC_PARTIAL_PO => 'Commande fournisseur partielle (Migration)',
        self::DOC_SUPPLIER_DEBT => 'Facture fournisseur à payer (Migration)',
        self::DOC_CUTOVER_BALANCE => 'À-nouveaux de bascule comptable (Migration)',
        self::DOC_STAY_CHECKIN => 'Arrivée séjour pendant panne',
        self::DOC_STAY_CHECKOUT => 'Départ séjour pendant panne',
        self::DOC_STAY_PAYMENT => 'Encaissement séjour pendant panne',
        self::DOC_RESTAURANT_TICKET => 'Ticket restaurant / bar pendant panne',
        self::DOC_SHOP_SALE => 'Vente boutique pendant panne',
        self::DOC_STOCK_MOVEMENT => 'Mouvement stock daté (Économat)',
        self::DOC_GOODS_RECEIPT => 'Livraison fournisseur datée',
        self::DOC_HOUSEKEEPING_TASK => 'Tâche d\'étage / recouche pendant panne',
        self::DOC_HISTORICAL_ARCHIVE => 'Pièce close archivée (Consultation)',
    ];

    public const DOCUMENT_TYPES_FINANCIERS = [
        self::DOC_OPEN_STAY,
        self::DOC_CLIENT_INVOICE,
        self::DOC_SUPPLIER_DEBT,
        self::DOC_CUTOVER_BALANCE,
        self::DOC_STAY_CHECKOUT,
        self::DOC_STAY_PAYMENT,
        self::DOC_RESTAURANT_TICKET,
        self::DOC_SHOP_SALE,
    ];

    public const CASH_NONE = 'none';

    public const CASH_OPEN_SESSION = 'open_session';

    public const CASH_ALREADY_IN_DRAWER = 'already_in_drawer';

    public const CASH_CLOSED_REGULARIZATION = 'closed_session_regularization';

    public const CASH_OPENING_INCLUDED = 'opening_balance_included';

    public const CASH_HANDLINGS = [
        self::CASH_NONE => 'Sans encaissement direct',
        self::CASH_OPEN_SESSION => 'Rattacher à une caisse ouverte',
        self::CASH_ALREADY_IN_DRAWER => 'Fonds déjà remis au tiroir (sans gonfler le théorique)',
        self::CASH_CLOSED_REGULARIZATION => 'Session clôturée — régularisation comptable à date ouverte',
        self::CASH_OPENING_INCLUDED => 'Déjà compris dans la balance d\'ouverture (Migration)',
    ];

    protected $fillable = [
        'recovery_case_id',
        'recovery_register_id',
        'service',
        'document_type',
        'source_origin',
        'external_reference',
        'content_hash',
        'real_occurred_at',
        'business_date',
        'accounting_date',
        'paper_author_name',
        'entered_by',
        'validated_by',
        'validated_at',
        'applied_by',
        'applied_at',
        'amount_cents',
        'deposit_cents',
        'cash_handling',
        'status',
        'payload',
        'preview_impact',
        'validation_errors',
        'matched_model_type',
        'matched_model_id',
        'target_model_type',
        'target_model_id',
        'resolution_note',
    ];

    protected $casts = [
        'real_occurred_at' => 'datetime',
        'business_date' => 'date',
        'accounting_date' => 'date',
        'validated_at' => 'datetime',
        'applied_at' => 'datetime',
        'amount_cents' => 'integer',
        'deposit_cents' => 'integer',
        'payload' => 'array',
        'preview_impact' => 'array',
        'validation_errors' => 'array',
    ];

    public function recoveryCase(): BelongsTo
    {
        return $this->belongsTo(RecoveryCase::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(RecoveryRegister::class, 'recovery_register_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RecoveryAttachment::class);
    }

    public function matchedModel(): MorphTo
    {
        return $this->morphTo('matched_model');
    }

    public function targetModel(): MorphTo
    {
        return $this->morphTo('target_model');
    }

    public function requiresFinancialApproval(): bool
    {
        return in_array($this->document_type, self::DOCUMENT_TYPES_FINANCIERS, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function documentTypeLabel(): string
    {
        return self::DOCUMENT_TYPES[$this->document_type] ?? $this->document_type;
    }

    public function cashHandlingLabel(): string
    {
        return self::CASH_HANDLINGS[$this->cash_handling] ?? $this->cash_handling;
    }

    public function formattedAmount(): string
    {
        return number_format($this->amount_cents / 100, 0, ',', ' ').' FCFA';
    }

    /** Empreinte SHA-256 stable pour distinguer rejeu idempotent vs conflit. */
    public static function computeHash(string $documentType, string $externalReference, array $payload): string
    {
        $canonical = self::canonicalize($payload);

        return hash('sha256', json_encode([
            'type' => $documentType,
            'ref' => $externalReference,
            'data' => $canonical,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $k => $v) {
            $value[$k] = self::canonicalize($v);
        }

        return $value;
    }
}
