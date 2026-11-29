<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce justificative ou contractuelle d'un dossier RH, classée par type,
 * date et version, rangée dans le stockage privé (disque local).
 */
class HrDocument extends Model
{
    use VaALaCorbeille;

    /** Types de pièces acceptés dans le dossier salarié. */
    public const TYPES = [
        'contrat' => 'Contrat signé',
        'avenant' => 'Avenant',
        'cni' => 'Pièce d\'identité (CNI / Passeport)',
        'cv' => 'CV / Dossier de candidature',
        'diplome' => 'Diplôme / Attestation',
        'certificat_medical' => 'Certificat médical',
        'attestation_cnps' => 'Attestation CNPS',
        'justificatif' => 'Justificatif administratif',
        'autre' => 'Autre pièce',
    ];

    /** Formats sûrs autorisés à l'import (hors fichiers exécutables). */
    public const EXTENSIONS_AUTORISEES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic'];

    /** Taille maximale en Ko (10 Mo). */
    public const TAILLE_MAX_KO = 10240;

    protected $fillable = [
        'employee_id',
        'contract_id',
        'replaced_document_id',
        'type',
        'title',
        'document_date',
        'expires_at',
        'version',
        'is_current',
        'is_confidential',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'uploaded_by',
        'notes',
    ];

    protected $casts = [
        'document_date' => 'date',
        'expires_at' => 'date',
        'version' => 'integer',
        'is_current' => 'boolean',
        'is_confidential' => 'boolean',
        'size_bytes' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(HrContract::class, 'contract_id');
    }

    public function replacedDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_document_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function formattedSize(): string
    {
        return $this->size_bytes >= 1048576
            ? number_format($this->size_bytes / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->size_bytes / 1024)).' Ko';
    }

    public function libelleCorbeille(): string
    {
        return "{$this->title} (v{$this->version})";
    }
}
