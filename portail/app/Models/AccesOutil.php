<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Accès d'un utilisateur à un outil (table acces_outils). */
class AccesOutil extends Pivot
{
    use HorodatageFrancais;

    protected $table = 'acces_outils';

    public $incrementing = false;
}
