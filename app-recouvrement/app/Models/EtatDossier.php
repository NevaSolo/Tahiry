<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Situation d'un dossier lors d'un import : évolution de l'impayé dans le temps. */
class EtatDossier extends Model
{
    protected $table = 'etats_dossiers';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
