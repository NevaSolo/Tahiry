<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Organisation extends Model
{
    use HorodatageFrancais;

    protected $table = 'organisations';

    protected $fillable = [
        'code', 'nom', 'type', 'nif', 'stat', 'adresse', 'telephone', 'email', 'chemin_logo', 'fuseau_horaire', 'statut',
    ];

    protected $attributes = [
        'statut' => 'actif',
    ];

    public function agences(): HasMany
    {
        return $this->hasMany(Agence::class, 'organisation_id');
    }

    public function utilisateurs(): HasMany
    {
        return $this->hasMany(Utilisateur::class, 'organisation_id');
    }

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class, 'organisation_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(TicketSupport::class, 'organisation_id');
    }

    /** Abonnement donnant actuellement accès aux outils (délai de grâce compris). */
    public function abonnementEnVigueur(): HasOne
    {
        return $this->hasOne(Abonnement::class, 'organisation_id')
            ->ofMany(['fin_le' => 'max'], fn ($requete) => $requete->enVigueur());
    }

    public function estActive(): bool
    {
        return $this->statut === 'actif';
    }
}
