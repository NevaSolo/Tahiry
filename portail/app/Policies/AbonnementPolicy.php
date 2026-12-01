<?php

namespace App\Policies;

use App\Models\Utilisateur;

/** Écran Abonnements (F-30) et demandes d'évolution (F-34) : administrateurs et facturation de l'organisation. */
class AbonnementPolicy
{
    public function viewAny(Utilisateur $acteur): bool
    {
        return $acteur->gereAbonnement();
    }

    public function create(Utilisateur $acteur): bool
    {
        return $acteur->gereAbonnement();
    }
}
