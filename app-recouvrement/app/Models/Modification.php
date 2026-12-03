<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal des modifications d'un dossier : ancienne et nouvelle valeur. */
class Modification extends Model
{
    protected $table = 'modifications';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];
}
