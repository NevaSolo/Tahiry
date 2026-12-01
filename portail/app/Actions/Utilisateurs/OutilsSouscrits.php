<?php

namespace App\Actions\Utilisateurs;

use App\Models\Organisation;
use App\Models\Outil;
use Illuminate\Support\Collection;

/** Outils inclus dans l'abonnement en vigueur d'une organisation. */
class OutilsSouscrits
{
    /** @return Collection<int, Outil> */
    public static function pour(Organisation $organisation): Collection
    {
        $organisation->loadMissing('abonnementEnVigueur.offre.outils');

        return ($organisation->abonnementEnVigueur?->offre->outils ?? collect())
            ->sortBy(fn (Outil $o) => [$o->ordre, $o->nom])
            ->values();
    }
}
