<?php

namespace App\Services;

use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\Organisation;
use App\Models\Outil;
use Illuminate\Support\Collection;

/** Outils à prévenir pour une organisation : ceux de son abonnement en vigueur. */
class OutilsSouscritsPourWebhook
{
    /** @return Collection<int, Outil> */
    public static function organisation(Organisation $organisation): Collection
    {
        // Rechargés sans cache de relation : le secret chiffré et l'adresse doivent être à jour
        return Outil::whereIn('id', OutilsSouscrits::pour($organisation)->pluck('id'))->get();
    }
}
