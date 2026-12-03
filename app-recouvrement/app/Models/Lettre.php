<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lettre de relance imprimée (lot 3). Jamais modifiée : c'est la trace de ce qui a été envoyé au client. */
class Lettre extends Model
{
    protected $table = 'lettres';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }
}
