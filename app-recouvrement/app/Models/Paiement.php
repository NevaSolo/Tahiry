<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paiement saisi à la main ou constaté à l'import (baisse de l'impayé). Jamais supprimé : annulé avec un motif. */
class Paiement extends Model
{
    protected $table = 'paiements';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    public const MOYENS = [
        'especes' => 'Espèces',
        'mvola' => 'MVola',
        'orange_money' => 'Orange Money',
        'airtel_money' => 'Airtel Money',
        'virement' => 'Virement',
        'cheque' => 'Chèque',
    ];

    protected $guarded = ['id'];

    protected $casts = ['date_paiement' => 'immutable_date', 'annule_le' => 'immutable_datetime', 'cree_le' => 'immutable_datetime', 'imputation' => 'array'];

    public function estAnnule(): bool
    {
        return $this->annule_le !== null;
    }
}
