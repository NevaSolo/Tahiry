<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Offre commerciale (table offres). Les prix sont en Ariary HT, entiers. */
class Offre extends Model
{
    use HorodatageFrancais;

    protected $table = 'offres';

    protected $fillable = ['code', 'nom', 'prix_mensuel', 'cycle_facturation', 'max_utilisateurs', 'est_active'];

    protected function casts(): array
    {
        return [
            'prix_mensuel' => 'integer',
            'max_utilisateurs' => 'integer',
            'est_active' => 'boolean',
        ];
    }

    public function outils(): BelongsToMany
    {
        return $this->belongsToMany(Outil::class, 'offre_outils', 'offre_id', 'outil_id');
    }

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class, 'offre_id');
    }
}
