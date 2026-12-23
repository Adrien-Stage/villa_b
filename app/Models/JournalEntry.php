<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Schema;

/**
 * Écriture comptable — un fait daté et figé.
 *
 * Une écriture validée ne se modifie ni ne se supprime : elle se corrige par
 * contre-passation. Toute insertion passe par LedgerService, seul garant de
 * l'équilibre débit/crédit et du respect des périodes verrouillées.
 */
class JournalEntry extends Model
{
    protected $fillable = [
        'journal_id',
        'fiscal_period_id',
        'entry_date',
        'value_date',
        'due_date',
        'reference',
        'piece_number',
        'invoice_number',
        'label',
        'source_type',
        'source_id',
        'schema',
        'posted_at',
        'reverses_id',
        'reversed_by_id',
        'created_by',
        'validated_by',
        'updated_by',
        'last_edited_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'value_date' => 'date',
        'due_date' => 'date',
        'posted_at' => 'datetime',
        'last_edited_at' => 'datetime',
    ];

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'fiscal_period_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function source(): MorphTo
    {
        return $this->morphTo('source');
    }

    public function isDraft(): bool
    {
        return $this->posted_at === null;
    }

    public function canBeEdited(): bool
    {
        return $this->isDraft() && ! ($this->period?->isLocked() ?? false);
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    public function number(): string
    {
        return sprintf('E-%08d', $this->id);
    }

    public function displayPieceNumber(): string
    {
        return $this->piece_number ?: ($this->reference ?: $this->number());
    }

    /**
     * Prochain numéro séquentiel global de saisie (modèle S-0001),
     * partagé quel que soit le type de pièce (Achat, Banque, Caisse, OD, Vente).
     */
    public static function nextPieceNumber(): string
    {
        if (! Schema::hasColumn('journal_entries', 'piece_number')) {
            return 'S-0001';
        }

        $max = 0;

        foreach (static::query()->whereNotNull('piece_number')->pluck('piece_number') as $code) {
            if (preg_match('/^S-(\d+)$/i', (string) $code, $matches)) {
                $seq = (int) $matches[1];
                if ($seq > $max) {
                    $max = $seq;
                }
            }
        }

        return sprintf('S-%04d', $max + 1);
    }

    public function isReversed(): bool
    {
        return $this->reversed_by_id !== null;
    }

    /** Une extourne ne s'extourne pas à son tour. */
    public function isReversal(): bool
    {
        return $this->reverses_id !== null;
    }

    public function totalDebit(): int
    {
        return (int) $this->lines->sum('debit');
    }

    public function totalCredit(): int
    {
        return (int) $this->lines->sum('credit');
    }

    public function isBalanced(): bool
    {
        return $this->totalDebit() === $this->totalCredit();
    }
}
