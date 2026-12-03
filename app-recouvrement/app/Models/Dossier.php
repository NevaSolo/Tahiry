<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Prêt en impayé suivi par le recouvrement. */
class Dossier extends Model
{
    protected $table = 'dossiers';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = 'modifie_le';

    public const EN_COURS = 'en_cours';

    public const REGULARISE = 'regularise';

    public const ORIGINE_IMPORT = 'import';

    public const ORIGINE_MANUELLE = 'manuel';

    /** Tranches de retard (jours) : libellé, borne basse, borne haute, couleur (charte du cahier des charges). */
    public const TRANCHES = [
        '1-30' => ['1 à 30 j', 0, 30, '#FBBF24'],
        '31-60' => ['31 à 60 j', 31, 60, '#F59E0B'],
        '61-90' => ['61 à 90 j', 61, 90, '#EF4444'],
        '91-180' => ['91 à 180 j', 91, 180, '#B91C1C'],
        '180+' => ['Plus de 180 j', 181, null, '#7F1D1D'],
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'date_premier_impaye' => 'immutable_date',
        'date_deblocage' => 'immutable_date',
        'derniere_action_le' => 'immutable_datetime',
        'regularise_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
    ];

    public function debiteur(): BelongsTo
    {
        return $this->belongsTo(Debiteur::class);
    }

    public function relances(): HasMany
    {
        return $this->hasMany(Relance::class);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function promesses(): HasMany
    {
        return $this->hasMany(Promesse::class);
    }

    public function modifications(): HasMany
    {
        return $this->hasMany(Modification::class);
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }

    public function etats(): HasMany
    {
        return $this->hasMany(EtatDossier::class);
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(Piece::class);
    }

    public function estEnCours(): bool
    {
        return $this->statut === self::EN_COURS;
    }

    public function joursRetard(): int
    {
        return max(0, (int) $this->date_premier_impaye->diffInDays(CarbonImmutable::today(), false));
    }

    public function tranche(): string
    {
        return self::trancheDe($this->joursRetard());
    }

    public static function trancheDe(int $jours): string
    {
        foreach (self::TRANCHES as $code => [, $min, $max]) {
            if ($max === null || $jours <= $max) {
                return $code;
            }
        }

        return '180+';
    }

    /** Filtre « tranche » traduit en dates : le premier impayé est entre aujourd'hui − max et aujourd'hui − min. */
    public function scopeTranche(Builder $requete, string $code): void
    {
        [, $min, $max] = self::TRANCHES[$code];
        $aujourdhui = CarbonImmutable::today();
        $requete->where('date_premier_impaye', '<=', $aujourdhui->subDays($min)->toDateString());
        if ($max !== null) {
            $requete->where('date_premier_impaye', '>=', $aujourdhui->subDays($max)->toDateString());
        }
    }

    /** Expression SQL du nombre de jours de retard (MySQL en production, SQLite pour les tests). */
    public static function sqlJoursRetard(): string
    {
        $aujourdhui = CarbonImmutable::today()->toDateString();

        return DB::getDriverName() === 'sqlite'
            ? "CAST(julianday('{$aujourdhui}') - julianday(dossiers.date_premier_impaye) AS INTEGER)"
            : "DATEDIFF('{$aujourdhui}', dossiers.date_premier_impaye)";
    }

    /** Priorité de relance : jours de retard × montant impayé (les plus urgents d'abord). */
    public static function sqlPriorite(): string
    {
        return '('.self::sqlJoursRetard().') * dossiers.montant_impaye';
    }

    /** Nouvelle répartition de l'impayé après un paiement : pénalités, puis intérêts, puis capital. */
    public function imputer(int $montant): array
    {
        $reste = $montant;
        $repartition = [];
        foreach (['impaye_penalites', 'impaye_interets', 'impaye_capital'] as $champ) {
            $pris = min($reste, (int) $this->{$champ});
            $repartition[$champ] = (int) $this->{$champ} - $pris;
            $reste -= $pris;
        }
        $repartition['montant_impaye'] = max(0, (int) $this->montant_impaye - $montant);

        return $repartition;
    }
}
