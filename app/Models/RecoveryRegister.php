<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Carnet papier, série de reçus ou lot d'export rattaché à un dossier de reprise.
 * Permet de détecter les numéros manquants dans une plage attendue.
 */
class RecoveryRegister extends Model
{
    protected $fillable = [
        'recovery_case_id',
        'service',
        'point_of_sale_id',
        'source_name',
        'series_code',
        'expected_start_number',
        'expected_end_number',
        'expected_count',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'expected_start_number' => 'integer',
        'expected_end_number' => 'integer',
        'expected_count' => 'integer',
    ];

    public function recoveryCase(): BelongsTo
    {
        return $this->belongsTo(RecoveryCase::class);
    }

    public function pointOfSale(): BelongsTo
    {
        return $this->belongsTo(PointOfSale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecoveryItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Liste des numéros attendus absents de la série déclarée (ex: tickets manquants).
     *
     * @return list<int>
     */
    public function missingNumbers(): array
    {
        if ($this->expected_start_number === null || $this->expected_end_number === null) {
            return [];
        }

        $presents = $this->items()
            ->pluck('external_reference')
            ->map(function (string $ref): ?int {
                if (preg_match('/(\d+)$/', $ref, $m)) {
                    return (int) $m[1];
                }

                return null;
            })
            ->filter(fn ($n) => $n !== null)
            ->all();

        $manquants = [];
        for ($n = $this->expected_start_number; $n <= $this->expected_end_number; $n++) {
            if (! in_array($n, $presents, true)) {
                $manquants[] = $n;
            }
        }

        return $manquants;
    }
}
