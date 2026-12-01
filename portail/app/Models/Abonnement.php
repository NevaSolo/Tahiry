<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Abonnement d'une organisation à une offre (table abonnements). */
class Abonnement extends Model
{
    use HorodatageFrancais;

    protected $table = 'abonnements';

    protected $fillable = [
        'organisation_id', 'offre_id', 'debut_le', 'fin_le', 'jours_grace', 'max_utilisateurs', 'statut',
    ];

    protected function casts(): array
    {
        return [
            'debut_le' => 'date',
            'fin_le' => 'date',
            'jours_grace' => 'integer',
            'max_utilisateurs' => 'integer',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function offre(): BelongsTo
    {
        return $this->belongsTo(Offre::class, 'offre_id');
    }

    public function factures(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Facture::class, 'abonnement_id');
    }

    /**
     * Abonnements qui donnent accès aux outils aujourd'hui :
     * statut actif, déjà commencés, et pas encore expirés une fois le délai de grâce écoulé.
     */
    public function scopeEnVigueur(Builder $requete): Builder
    {
        $aujourdhui = Carbon::today()->toDateString();

        // fin_le + jours_grace : syntaxe différente selon le moteur (MySQL en réel, SQLite pour les tests)
        $finAvecGrace = $requete->getConnection()->getDriverName() === 'sqlite'
            ? "date(fin_le, '+' || jours_grace || ' days')"
            : 'DATE_ADD(fin_le, INTERVAL jours_grace DAY)';

        return $requete
            ->where('statut', 'actif')
            ->whereDate('debut_le', '<=', $aujourdhui)
            ->whereRaw("{$finAvecGrace} >= ?", [$aujourdhui]);
    }

    /** Nombre de jours avant la fin de l'abonnement (négatif pendant le délai de grâce). */
    public function joursRestants(): int
    {
        return (int) Carbon::today()->diffInDays($this->fin_le, false);
    }

    public function estEnDelaiDeGrace(): bool
    {
        return $this->joursRestants() < 0;
    }

    /** Dernier jour d'accès aux outils : fin de l'abonnement + délai de grâce. */
    public function finAcces(): Carbon
    {
        return $this->fin_le->copy()->addDays($this->jours_grace);
    }

    /** Part de la période déjà écoulée, de 0 à 100. */
    public function progression(): int
    {
        $total = max(1, $this->debut_le->diffInDays($this->fin_le));
        $ecoule = $this->debut_le->diffInDays(Carbon::today(), false);

        return (int) max(0, min(100, round($ecoule / $total * 100)));
    }

    /**
     * Statut lisible pour l'historique : en_cours, a_venir, expire, ou le statut stocké (suspendu, annule).
     */
    public function etat(): string
    {
        if ($this->statut !== 'actif') {
            return $this->statut;
        }

        return match (true) {
            $this->debut_le->isFuture() => 'a_venir',
            $this->finAcces()->lt(Carbon::today()) => 'expire',
            default => 'en_cours',
        };
    }

    public function limiteUtilisateurs(): ?int
    {
        return $this->max_utilisateurs ?? $this->offre?->max_utilisateurs;
    }
}
