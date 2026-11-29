<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace métier datée des changements d'un dossier salarié (affectation, poste,
 * contrat, statut, sortie/retour, liaison de compte Wetchah).
 */
class HrEmployeeHistory extends Model
{
    public const EVENT_EMBAUCHE = 'embauche';

    public const EVENT_AFFECTATION = 'affectation';

    public const EVENT_STATUT = 'statut';

    public const EVENT_CONTRAT = 'contrat';

    public const EVENT_SORTIE = 'sortie';

    public const EVENT_RETOUR = 'retour';

    public const EVENT_LIAISON_COMPTE = 'liaison_compte';

    public const EVENT_FICHE = 'fiche';

    public const EVENT_PIECE = 'piece';

    public const EVENTS = [
        self::EVENT_EMBAUCHE => 'Embauche',
        self::EVENT_AFFECTATION => 'Changement d\'affectation / poste',
        self::EVENT_STATUT => 'Changement de statut',
        self::EVENT_CONTRAT => 'Contrat / Avenant',
        self::EVENT_SORTIE => 'Sortie d\'effectif',
        self::EVENT_RETOUR => 'Réembauche / Retour',
        self::EVENT_LIAISON_COMPTE => 'Liaison compte Wetchah',
        self::EVENT_FICHE => 'Mise à jour fiche',
        self::EVENT_PIECE => 'Pièce justificative',
    ];

    protected $fillable = [
        'employee_id',
        'event_type',
        'effective_at',
        'summary',
        'old_values',
        'new_values',
        'reason',
        'actor_id',
    ];

    protected $casts = [
        'effective_at' => 'date',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function eventLabel(): string
    {
        return self::EVENTS[$this->event_type] ?? $this->event_type;
    }
}
