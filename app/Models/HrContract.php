<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contrat de travail (ou avenant) rattaché à un dossier salarié.
 * Le salaire de base est stocké en centimes entiers (FCFA × 100), sans flottant.
 */
class HrContract extends Model
{
    use VaALaCorbeille;

    public const STATUT_ACTIF = 'actif';

    public const STATUT_REMPLACE = 'remplace';

    public const STATUT_CLOS = 'clos';

    public const STATUT_ANNULE = 'annule';

    public const STATUTS = [
        self::STATUT_ACTIF => 'Actif',
        self::STATUT_REMPLACE => 'Remplacé',
        self::STATUT_CLOS => 'Clôturé',
        self::STATUT_ANNULE => 'Annulé',
    ];

    public const TYPES = [
        'cdi' => 'CDI',
        'cdd' => 'CDD',
        'essai' => 'Période d\'essai',
        'stage' => 'Stage',
        'consultant' => 'Prestation / Consultant',
        'journalier' => 'Journalier / Extra',
    ];

    protected $fillable = [
        'employee_id',
        'employment_period_id',
        'contract_type',
        'reference',
        'job_title',
        'department_id',
        'starts_at',
        'ends_at',
        'effective_at',
        'base_salary_cents',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'effective_at' => 'date',
        'base_salary_cents' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(HrEmploymentPeriod::class, 'employment_period_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(HrDocument::class, 'contract_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->contract_type] ?? strtoupper($this->contract_type);
    }

    public function statusLabel(): string
    {
        return self::STATUTS[$this->status] ?? $this->status;
    }

    /** Salaire en francs entiers pour l'affichage (hors flottant). */
    public function baseSalaryFcfa(): ?int
    {
        return $this->base_salary_cents !== null ? intdiv($this->base_salary_cents, 100) : null;
    }

    public function libelleCorbeille(): string
    {
        $ref = $this->reference ?: $this->typeLabel();

        return "{$ref} — {$this->job_title}";
    }
}
