<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dossier de reprise des données : migration d'établissement (bascule) ou
 * reprise d'une période d'indisponibilité (panne / registres papier).
 */
class RecoveryCase extends Model
{
    use HasFactory;
    use VaALaCorbeille;

    public const TYPE_MIGRATION = 'migration';

    public const TYPE_OUTAGE = 'outage';

    public const TYPES = [
        self::TYPE_MIGRATION => 'Migration d\'établissement',
        self::TYPE_OUTAGE => 'Période d\'indisponibilité',
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RECONCILED = 'reconciled';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Brouillon',
        self::STATUS_IN_PROGRESS => 'En cours',
        self::STATUS_RECONCILED => 'Rapproché',
        self::STATUS_CLOSED => 'Clôturé',
    ];

    public const SERVICES = [
        'hebergement' => 'Hébergement & Réception',
        'restaurant' => 'Restaurant & Bar',
        'boutique' => 'Boutique',
        'economat' => 'Économat & Dépôts',
        'achats' => 'Achats & Fournisseurs',
        'housekeeping' => 'Housekeeping / Étages',
        'comptabilite' => 'Comptabilité & Caisses',
        'archive' => 'Archive historique',
    ];

    protected $fillable = [
        'reference',
        'type',
        'title',
        'source_system',
        'timezone',
        'cutover_at',
        'period_start_at',
        'period_end_at',
        'services',
        'status',
        'reference_totals',
        'notes',
        'rollback_notes',
        'created_by',
        'validated_by',
        'validated_at',
        'closed_by',
        'closed_at',
        'tenant_id',
    ];

    protected $casts = [
        'cutover_at' => 'datetime',
        'period_start_at' => 'datetime',
        'period_end_at' => 'datetime',
        'services' => 'array',
        'reference_totals' => 'array',
        'validated_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function registers(): HasMany
    {
        return $this->hasMany(RecoveryRegister::class)->orderBy('service')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecoveryItem::class)->orderBy('real_occurred_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RecoveryAttachment::class)->orderByDesc('created_at');
    }

    public function archives(): HasMany
    {
        return $this->hasMany(RecoveryArchive::class)->orderByDesc('document_date');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function libelleCorbeille(): string
    {
        return "{$this->reference} — {$this->title}";
    }
}
