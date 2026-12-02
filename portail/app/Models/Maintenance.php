<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Maintenance planifiée d'un outil (table maintenances, F-14). Pendant la fenêtre, l'outil ne s'ouvre pas depuis le portail. */
class Maintenance extends Model
{
    use HorodatageFrancais;

    protected $table = 'maintenances';

    protected $fillable = ['outil_id', 'debut_le', 'fin_le', 'message', 'cree_par', 'annulee_le'];

    protected function casts(): array
    {
        return ['debut_le' => 'datetime', 'fin_le' => 'datetime', 'annulee_le' => 'datetime'];
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }

    /** Maintenances non annulées qui ne sont pas encore terminées (en cours ou à venir). */
    public function scopeAVenirOuEnCours(Builder $requete): Builder
    {
        return $requete->whereNull('annulee_le')->where('fin_le', '>', now())->orderBy('debut_le');
    }

    public function estEnCours(): bool
    {
        return ! $this->annulee_le && $this->debut_le->lte(now()) && $this->fin_le->gt(now());
    }

    public function resume(): array
    {
        return [
            'id' => $this->id,
            'debutLe' => $this->debut_le->toIso8601String(),
            'finLe' => $this->fin_le->toIso8601String(),
            'message' => $this->message,
            'enCours' => $this->estEnCours(),
        ];
    }
}
