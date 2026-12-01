<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande de démonstration d'un outil (table demandes_demo). */
class DemandeDemo extends Model
{
    use HorodatageFrancais;

    public const STATUTS_OUVERTS = ['nouvelle', 'contactee'];

    protected $table = 'demandes_demo';

    protected $fillable = ['organisation_id', 'utilisateur_id', 'outil_id', 'message', 'statut', 'assignee_a'];

    protected $attributes = [
        'statut' => 'nouvelle',
    ];

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }
}
