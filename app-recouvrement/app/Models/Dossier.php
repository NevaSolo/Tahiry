<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Prêt suivi par le recouvrement : en impayé (import ou saisie à la main), ou géré avec un échéancier calculé par
 * l'outil (App\Services\ServiceEcheancier), qui peut alors être « à jour ».
 */
class Dossier extends Model
{
    protected $table = 'dossiers';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = 'modifie_le';

    public const EN_COURS = 'en_cours';

    public const REGULARISE = 'regularise';

    /** Prêt avec échéancier sans aucune échéance en retard : hors des listes d'impayés. */
    public const A_JOUR = 'a_jour';

    public const METHODES = [
        'degressif' => 'Dégressif (mensualité constante, intérêts sur le capital restant dû)',
        'lineaire' => 'Linéaire (intérêts sur le capital de départ, répartis à parts égales)',
    ];

    public const ORIGINE_IMPORT = 'import';

    public const ORIGINE_MANUELLE = 'manuel';

    /** Tranches de retard (jours) : libellé, borne basse, borne haute, couleur (charte du cahier des charges). */
    /**
     * Tranches de retard de l'organisation (paramètres, lot 4) : code => [libellé, jours min, jours max, couleur].
     * Par défaut 1–30, 31–60, 61–90, 91–180 et plus de 180 jours.
     */
    public static function tranches(?string $organisation = null): array
    {
        return app(\App\Services\Parametres::class)->tranches($organisation ?? self::organisationCourante());
    }

    /** Organisation de la personne connectée (null en ligne de commande). */
    public static function organisationCourante(): ?string
    {
        return app()->bound(\App\Services\Contexte::class) ? app(\App\Services\Contexte::class)->organisation : null;
    }

    protected $guarded = ['id'];

    protected $casts = [
        'date_premier_impaye' => 'immutable_date',
        'date_deblocage' => 'immutable_date',
        'derniere_action_le' => 'immutable_datetime',
        'regularise_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
        'date_premiere_echeance' => 'immutable_date',
        'avec_echeancier' => 'boolean',
        'taux_annuel' => 'float',
        'taux_penalite' => 'float',
    ];

    public function echeances(): HasMany
    {
        return $this->hasMany(Echeance::class)->orderBy('numero');
    }

    /** Libellé du statut (un prêt avec échéancier entièrement remboursé est « soldé »). */
    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::EN_COURS => 'En cours',
            self::A_JOUR => 'À jour',
            default => $this->avec_echeancier ? 'Soldé' : 'Régularisé',
        };
    }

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

    public function lettres(): HasMany
    {
        return $this->hasMany(Lettre::class);
    }

    public function estEnCours(): bool
    {
        return $this->statut === self::EN_COURS;
    }

    public function joursRetard(): int
    {
        return $this->date_premier_impaye ? max(0, (int) $this->date_premier_impaye->diffInDays(CarbonImmutable::today(), false)) : 0;
    }

    public function tranche(): string
    {
        return self::trancheDe($this->joursRetard(), $this->organisation);
    }

    public static function trancheDe(int $jours, ?string $organisation = null): string
    {
        $tranches = self::tranches($organisation);
        foreach ($tranches as $code => [, , $max]) {
            if ($max === null || $jours <= $max) {
                return $code;
            }
        }

        return array_key_last($tranches);
    }

    /** [libellé, couleur] de la tranche d'un retard. */
    public static function libelleTranche(int $jours, ?string $organisation = null): array
    {
        [$libelle, , , $couleur] = self::tranches($organisation)[self::trancheDe($jours, $organisation)];

        return [$libelle, $couleur];
    }

    /** Filtre « tranche » traduit en dates : le premier impayé est entre aujourd'hui − max et aujourd'hui − min. */
    public function scopeTranche(Builder $requete, string $code): void
    {
        [, $min, $max] = self::tranches()[$code];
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
