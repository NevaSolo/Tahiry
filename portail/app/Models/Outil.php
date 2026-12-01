<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Outil du catalogue (table outils). */
class Outil extends Model
{
    use HorodatageFrancais;

    protected $table = 'outils';

    protected $fillable = [
        'code', 'sigle', 'nom', 'description', 'presentation', 'prix_indicatif', 'url', 'couleur', 'icone',
        'roles_json', 'client_oidc_id', 'url_sante', 'url_webhook', 'secret_webhook', 'ordre', 'statut',
    ];

    /** Le secret de signature ne sort jamais dans les réponses JSON ni les props Inertia. */
    protected $hidden = ['secret_webhook'];

    protected function casts(): array
    {
        return [
            'secret_webhook' => 'encrypted',
            'roles_json' => 'array',
            'prix_indicatif' => 'integer',
            'ordre' => 'integer',
        ];
    }

    public function offres(): BelongsToMany
    {
        return $this->belongsToMany(Offre::class, 'offre_outils', 'outil_id', 'offre_id');
    }

    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(Utilisateur::class, 'acces_outils', 'outil_id', 'utilisateur_id')
            ->using(AccesOutil::class)
            ->withPivot('role')
            ->withTimestamps('cree_le', 'modifie_le');
    }

    /** Outils visibles dans le catalogue (hors outils désactivés), dans l'ordre d'affichage. */
    public function scopeVisibles(Builder $requete): Builder
    {
        return $requete->where('statut', '!=', 'inactif')->orderBy('ordre')->orderBy('nom');
    }
}
