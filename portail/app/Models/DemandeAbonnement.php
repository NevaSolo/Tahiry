<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande d'évolution d'abonnement (table demandes_abonnement, F-34). */
class DemandeAbonnement extends Model
{
    use HorodatageFrancais;

    public const TYPES = ['renouvellement', 'ajout_outil', 'changement_offre', 'utilisateurs_supplementaires'];
    public const LIBELLES_TYPES = [
        'renouvellement' => 'Renouvellement',
        'ajout_outil' => 'Ajout d’un outil',
        'changement_offre' => 'Changement d’offre',
        'utilisateurs_supplementaires' => 'Utilisateurs supplémentaires',
    ];
    public const STATUTS = ['nouvelle', 'en_cours', 'traitee', 'refusee'];
    public const STATUTS_OUVERTS = ['nouvelle', 'en_cours'];
    public const STATUTS_FERMES = ['traitee', 'refusee'];

    protected $table = 'demandes_abonnement';

    protected $fillable = [
        'organisation_id', 'utilisateur_id', 'type', 'outil_id', 'offre_id', 'nombre_utilisateurs', 'message', 'statut', 'traitee_par',
        'assignee_a', 'note_interne', 'reponse', 'traitee_le',
    ];

    protected $attributes = [
        'statut' => 'nouvelle',
    ];

    protected function casts(): array
    {
        return ['nombre_utilisateurs' => 'integer', 'traitee_le' => 'datetime'];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'assignee_a');
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }

    public function offre(): BelongsTo
    {
        return $this->belongsTo(Offre::class, 'offre_id');
    }

    public function scopeOuvertes(Builder $requete): Builder
    {
        return $requete->whereIn('statut', self::STATUTS_OUVERTS);
    }
}
