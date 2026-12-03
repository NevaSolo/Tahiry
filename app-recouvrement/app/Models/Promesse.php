<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promesse de paiement recueillie lors d'une relance.
 * Statut recalculé à chaque paiement, import et chaque jour (App\Services\ServicePromesses).
 */
class Promesse extends Model
{
    protected $table = 'promesses';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    public const EN_COURS = 'en_cours';

    public const TENUE = 'tenue';

    public const TENUE_PARTIE = 'tenue_partie';

    public const ROMPUE = 'rompue';

    public const REMPLACEE = 'remplacee';

    public const STATUTS = [
        self::EN_COURS => 'En cours',
        self::TENUE => 'Tenue',
        self::TENUE_PARTIE => 'Tenue en partie',
        self::ROMPUE => 'Rompue',
        self::REMPLACEE => 'Remplacée',
    ];

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime', 'echeance' => 'immutable_date', 'statut_le' => 'immutable_datetime'];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    /** Dernier jour où un paiement compte encore pour cette promesse. */
    public function limite(): CarbonImmutable
    {
        return $this->echeance->addDays(app(\App\Services\Parametres::class)->entier($this->dossier?->organisation, 'tolerance_promesses'));
    }

    /** Libellé affiché : « Aujourd'hui » et « En retard » pour les promesses en cours. */
    public function etat(): string
    {
        if ($this->statut !== self::EN_COURS) {
            return self::STATUTS[$this->statut] ?? $this->statut;
        }
        $aujourdhui = CarbonImmutable::today();

        return match (true) {
            $this->echeance->equalTo($aujourdhui) => 'Aujourd\'hui',
            $this->echeance->lessThan($aujourdhui) => 'En retard',
            default => 'En cours',
        };
    }

    /** Couleurs du badge : fond, texte. */
    public function couleurs(): array
    {
        return match ($this->etat()) {
            'Tenue' => ['#dcfce7', '#166534'],
            'Tenue en partie', 'Aujourd\'hui', 'En retard' => ['#fef3c7', '#92400e'],
            'Rompue' => ['#fee2e2', '#991b1b'],
            'Remplacée' => ['#f1f5f9', '#64748b'],
            default => ['#e0f2fe', '#075985'],
        };
    }
}
