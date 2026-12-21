<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce justificative (photo de carnet papier, export PDF/CSV d'origine)
 * stockée sur le disque privé de l'établissement.
 */
class RecoveryAttachment extends Model
{
    use VaALaCorbeille;

    public const EXTENSIONS_AUTORISEES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'csv', 'xlsx', 'xls'];

    public const TAILLE_MAX_KO = 15360;

    protected $fillable = [
        'recovery_case_id',
        'recovery_item_id',
        'title',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    public function recoveryCase(): BelongsTo
    {
        return $this->belongsTo(RecoveryCase::class);
    }

    public function recoveryItem(): BelongsTo
    {
        return $this->belongsTo(RecoveryItem::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function formattedSize(): string
    {
        return $this->size_bytes >= 1048576
            ? number_format($this->size_bytes / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->size_bytes / 1024)).' Ko';
    }

    public function libelleCorbeille(): string
    {
        return $this->title;
    }
}
