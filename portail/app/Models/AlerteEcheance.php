<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alerte d'échéance envoyée (table alertes_echeance, F-31). */
class AlerteEcheance extends Model
{
    public const CREATED_AT = 'envoyee_le';
    public const UPDATED_AT = null;

    protected $table = 'alertes_echeance';

    protected $fillable = ['abonnement_id', 'palier', 'jours_restants', 'destinataires'];

    protected function casts(): array
    {
        return ['envoyee_le' => 'datetime'];
    }

    public function abonnement(): BelongsTo
    {
        return $this->belongsTo(Abonnement::class, 'abonnement_id');
    }
}
