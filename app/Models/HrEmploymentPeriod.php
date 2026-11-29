<?php

namespace App\Models;

use App\Models\Concerns\VaALaCorbeille;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Période d'emploi continue d'un salarié : ouverte à l'embauche, close à la
 * sortie, et réouverte lors d'un retour sur la même fiche salarié.
 */
class HrEmploymentPeriod extends Model
{
    use VaALaCorbeille;

    protected $fillable = [
        'employee_id',
        'department_id',
        'job_title',
        'started_at',
        'ended_at',
        'end_reason',
        'is_current',
        'notes',
        'created_by',
        'closed_by',
    ];

    protected $casts = [
        'started_at' => 'date',
        'ended_at' => 'date',
        'is_current' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(HrContract::class, 'employment_period_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function libelleCorbeille(): string
    {
        $debut = $this->started_at?->format('d/m/Y') ?? '—';

        return "Période {$this->job_title} ({$debut})";
    }
}
