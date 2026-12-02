<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Période d'indisponibilité d'un outil détectée par le contrôle de santé (table incidents_outils, F-14). */
class IncidentOutil extends Model
{
    use HorodatageFrancais;

    protected $table = 'incidents_outils';

    protected $fillable = ['outil_id', 'debut_le', 'fin_le', 'cause'];

    protected function casts(): array
    {
        return ['debut_le' => 'datetime', 'fin_le' => 'datetime'];
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }

    /** Durée en minutes (jusqu'à maintenant si l'incident est en cours). */
    public function minutes(): int
    {
        return (int) max(1, round($this->debut_le->diffInSeconds($this->fin_le ?? now()) / 60));
    }
}
