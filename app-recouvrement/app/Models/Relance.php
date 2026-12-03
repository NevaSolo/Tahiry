<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Action de recouvrement (appel, visite…) : jamais modifiée après coup. */
class Relance extends Model
{
    protected $table = 'relances';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    public const TYPES = [
        'appel' => 'Appel',
        'visite' => 'Visite',
        'sms' => 'SMS envoyé depuis son téléphone',
        'courrier' => 'Courrier',
        'rdv' => 'RDV en agence',
    ];

    public const RESULTATS = [
        'joint' => 'Joint',
        'injoignable' => 'Injoignable',
        'refus' => 'Refus de payer',
        'promesse' => 'Promesse de paiement',
    ];

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime'];

    public function promesse(): HasOne
    {
        return $this->hasOne(Promesse::class);
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(Piece::class);
    }
}
