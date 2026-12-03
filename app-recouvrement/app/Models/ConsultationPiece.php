<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ouverture ou téléchargement d'une pièce jointe (journal exigé pour les données personnelles). */
class ConsultationPiece extends Model
{
    protected $table = 'consultations_pieces';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];
}
