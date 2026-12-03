<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Photo d'identité d'un débiteur ou pièce jointe d'un dossier (fichier privé). */
class Piece extends Model
{
    protected $table = 'pieces';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    public const TYPES = [
        'photo_identite' => 'Photo d\'identité',
        'cin_recto' => 'CIN recto',
        'cin_verso' => 'CIN verso',
        'contrat' => 'Contrat de prêt',
        'garantie' => 'Garantie',
        'visite' => 'Photo de visite',
        'recu' => 'Reçu de paiement',
        'courrier' => 'Courrier signé',
        'autre' => 'Autre document',
    ];

    protected $guarded = ['id'];

    protected $casts = ['cree_le' => 'immutable_datetime', 'supprime_le' => 'immutable_datetime'];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function debiteur(): BelongsTo
    {
        return $this->belongsTo(Debiteur::class);
    }

    public function relance(): BelongsTo
    {
        return $this->belongsTo(Relance::class);
    }

    public function scopeActives(Builder $requete): void
    {
        $requete->whereNull('supprime_le');
    }

    public function estImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function estSupprimee(): bool
    {
        return $this->supprime_le !== null;
    }

    public function libelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** « 840 Ko », « 1,2 Mo » */
    public function tailleLisible(): string
    {
        return $this->taille < 1024 * 1024
            ? max(1, (int) round($this->taille / 1024)).' Ko'
            : number_format($this->taille / 1024 / 1024, 1, ',', ' ').' Mo';
    }
}
