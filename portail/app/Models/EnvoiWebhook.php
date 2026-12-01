<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Envoi d'un webhook à un outil (table envois_webhooks, F-73). */
class EnvoiWebhook extends Model
{
    use HorodatageFrancais;

    protected $table = 'envois_webhooks';

    protected $fillable = [
        'identifiant', 'outil_id', 'evenement', 'donnees_json', 'cle_unicite', 'statut', 'tentatives',
        'dernier_code_http', 'derniere_erreur', 'livre_le',
    ];

    protected $attributes = [
        'statut' => 'en_attente',
        'tentatives' => 0,
    ];

    protected function casts(): array
    {
        return [
            'donnees_json' => 'array',
            'livre_le' => 'datetime',
            'tentatives' => 'integer',
            'dernier_code_http' => 'integer',
        ];
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }
}
