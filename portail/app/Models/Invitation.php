<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Invitation d'un utilisateur (table invitations). */
class Invitation extends Model
{
    use HorodatageFrancais;

    protected $table = 'invitations';

    protected $fillable = [
        'organisation_id', 'utilisateur_id', 'invite_par', 'email', 'nombre_envois',
        'envoyee_le', 'expire_le', 'acceptee_le', 'annulee_le',
    ];

    protected function casts(): array
    {
        return [
            'envoyee_le' => 'datetime',
            'expire_le' => 'datetime',
            'acceptee_le' => 'datetime',
            'annulee_le' => 'datetime',
            'nombre_envois' => 'integer',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function invitePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'invite_par');
    }

    /** Ni acceptée ni annulée (expirée ou non). */
    public function scopeEnAttente(Builder $requete): Builder
    {
        return $requete->whereNull('acceptee_le')->whereNull('annulee_le');
    }

    public function estExpiree(): bool
    {
        return $this->expire_le->isPast();
    }
}
