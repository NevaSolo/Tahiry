<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historique des affectations d'un dossier à un agent. */
class Affectation extends Model
{
    protected $table = 'affectations';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];
}
