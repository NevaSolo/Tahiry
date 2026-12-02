<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Notification affichée sous la cloche du portail (table notifications_utilisateurs, F-40). */
class NotificationUtilisateur extends Model
{
    use HorodatageFrancais;

    protected $table = 'notifications_utilisateurs';

    protected $fillable = ['utilisateur_id', 'type', 'titre', 'texte', 'lien', 'lue_le'];

    protected function casts(): array
    {
        return ['lue_le' => 'datetime'];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function scopeNonLues(Builder $requete): Builder
    {
        return $requete->whereNull('lue_le');
    }

    public function resume(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'titre' => $this->titre,
            'texte' => $this->texte,
            'lien' => $this->lien,
            'lue' => $this->lue_le !== null,
            'creeLe' => $this->cree_le?->toIso8601String(),
        ];
    }
}
