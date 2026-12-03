<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Personne ou entreprise qui doit de l'argent à l'institution (un débiteur peut avoir plusieurs prêts). */
class Debiteur extends Model
{
    protected $table = 'debiteurs';

    const CREATED_AT = 'cree_le';

    const UPDATED_AT = 'modifie_le';

    protected $guarded = ['id'];

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }

    /** Photo d'identité actuelle : la plus récente non supprimée (les précédentes restent dans l'historique). */
    public function photo(): HasOne
    {
        return $this->hasOne(Piece::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('type', 'photo_identite')->whereNull('supprime_le'));
    }
}
