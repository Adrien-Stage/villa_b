<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Dossier RH d'un salarié de l'établissement (avec ou sans compte Wetchah).
 */
class HrEmployee extends Model
{
    use HasFactory;
    use VaALaCorbeille;

    public const STATUT_ACTIF = 'actif';

    public const STATUT_EN_CONGE = 'en_conge';

    public const STATUT_SUSPENDU = 'suspendu';

    public const STATUT_SORTI = 'sorti';

    public const STATUTS = [
        self::STATUT_ACTIF => 'En poste',
        self::STATUT_EN_CONGE => 'En congé',
        self::STATUT_SUSPENDU => 'Suspendu',
        self::STATUT_SORTI => 'Sorti',
    ];

    public const GENRES = [
        'M' => 'Masculin',
        'F' => 'Féminin',
        'autre' => 'Autre',
    ];

    protected $fillable = [
        'matricule',
        'user_id',
        'department_id',
        'work_regime_id',
        'first_name',
        'last_name',
        'gender',
        'birth_date',
        'birth_place',
        'nationality',
        'national_id_number',
        'cnps_number',
        'personal_email',
        'phone',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'job_title',
        'status',
        'hired_at',
        'left_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'hired_at' => 'date',
        'left_at' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function workRegime(): BelongsTo
    {
        return $this->belongsTo(WorkRegime::class, 'work_regime_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(HrEmploymentPeriod::class, 'employee_id')->orderByDesc('started_at')->orderByDesc('id');
    }

    public function currentPeriod(): HasOne
    {
        return $this->hasOne(HrEmploymentPeriod::class, 'employee_id')->where('is_current', true)->latestOfMany('started_at');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(HrContract::class, 'employee_id')->orderByDesc('effective_at')->orderByDesc('id');
    }

    public function activeContract(): HasOne
    {
        return $this->hasOne(HrContract::class, 'employee_id')
            ->where('status', HrContract::STATUT_ACTIF)
            ->latestOfMany('effective_at');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(HrDocument::class, 'employee_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(HrEmployeeHistory::class, 'employee_id')->orderByDesc('effective_at')->orderByDesc('id');
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function statusLabel(): string
    {
        return self::STATUTS[$this->status] ?? $this->status;
    }

    public function hasAccount(): bool
    {
        return $this->user_id !== null;
    }

    public function libelleCorbeille(): string
    {
        return "{$this->fullName()} ({$this->matricule})";
    }
}
