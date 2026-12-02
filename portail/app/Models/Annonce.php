<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Annonce publiée par l'équipe Tahiry sur le lanceur (table annonces, F-15). */
class Annonce extends Model
{
    use HorodatageFrancais;

    public const NIVEAUX = ['information', 'nouveaute', 'important'];

    protected $table = 'annonces';

    protected $fillable = [
        'titre', 'texte', 'niveau', 'lien', 'libelle_lien', 'debut_le', 'fin_le', 'organisation_ids', 'roles',
        'dans_la_cloche', 'diffusee_le', 'cree_par', 'retiree_le',
    ];

    protected function casts(): array
    {
        return [
            'debut_le' => 'datetime', 'fin_le' => 'datetime', 'diffusee_le' => 'datetime', 'retiree_le' => 'datetime',
            'organisation_ids' => 'array', 'roles' => 'array', 'dans_la_cloche' => 'boolean',
        ];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'cree_par');
    }

    /** Annonces affichées en ce moment (commencées, non terminées, non retirées). */
    public function scopeEnCours(Builder $requete): Builder
    {
        return $requete->whereNull('retiree_le')->where('debut_le', '<=', now())
            ->where(fn ($q) => $q->whereNull('fin_le')->orWhere('fin_le', '>', now()));
    }

    /** Annonces destinées à cet utilisateur (organisation et rôle), en cours et non fermées par lui. */
    public function scopeVisiblesPar(Builder $requete, Utilisateur $utilisateur): Builder
    {
        return $requete->enCours()
            ->where(fn ($q) => $q->whereNull('organisation_ids')->orWhereJsonContains('organisation_ids', $utilisateur->organisation_id))
            ->where(fn ($q) => $q->whereNull('roles')->orWhereJsonContains('roles', $utilisateur->role_portail))
            ->whereNotIn('id', AnnonceFermee::where('utilisateur_id', $utilisateur->id)->select('annonce_id'));
    }

    /** Destinataires (utilisateurs actifs visés), pour la cloche. */
    public function destinataires(): Builder
    {
        return Utilisateur::query()->where('statut', 'actif')
            ->when($this->organisation_ids, fn ($q) => $q->whereIn('organisation_id', $this->organisation_ids))
            ->when($this->roles, fn ($q) => $q->whereIn('role_portail', $this->roles))
            ->whereHas('organisation', fn ($q) => $q->where('statut', 'actif'));
    }

    public function etat(): string
    {
        return match (true) {
            $this->retiree_le !== null => 'retiree',
            $this->debut_le->isFuture() => 'programmee',
            $this->fin_le !== null && $this->fin_le->isPast() => 'terminee',
            default => 'en_cours',
        };
    }

    /** Pour le bandeau du lanceur. */
    public function resume(): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'texte' => $this->texte,
            'niveau' => $this->niveau,
            'lien' => $this->lien,
            'libelleLien' => $this->libelle_lien,
            'lienExterne' => $this->lien !== null && ! str_starts_with($this->lien, '/'),
        ];
    }
}
