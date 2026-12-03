<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Import de l'état des impayés : d'abord un aperçu (rien n'est modifié), puis la validation applique les lignes.
 */
class Import extends Model
{
    protected $table = 'imports';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = null;

    public const APERCU = 'apercu';

    public const VALIDE = 'valide';

    public const ANNULE = 'annule';

    protected $guarded = ['id'];

    protected $casts = [
        'resume' => 'array',
        'erreurs' => 'array',
        'valide_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
    ];

    protected $hidden = ['lignes'];

    /** Lignes valides analysées, prêtes à appliquer. */
    public function lignesAnalysees(): array
    {
        return $this->lignes ? json_decode($this->lignes, true) : [];
    }

    /** @return list<array{ligne: int, numero_pret: ?string, message: string, niveau: string}> */
    public function erreursBloquantes(): array
    {
        return array_values(array_filter($this->erreurs ?? [], fn ($e) => $e['niveau'] === 'erreur'));
    }

    public function avertissements(): array
    {
        return array_values(array_filter($this->erreurs ?? [], fn ($e) => $e['niveau'] === 'avertissement'));
    }
}
