<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;

/** Favori et position d'un outil pour un utilisateur (table preferences_outils, F-13). */
class PreferenceOutil extends Model
{
    use HorodatageFrancais;

    protected $table = 'preferences_outils';

    protected $fillable = ['utilisateur_id', 'outil_id', 'epingle', 'position'];

    protected function casts(): array
    {
        return ['epingle' => 'boolean', 'position' => 'integer'];
    }
}
