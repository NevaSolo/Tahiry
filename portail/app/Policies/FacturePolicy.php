<?php

namespace App\Policies;

use App\Models\Facture;
use App\Models\Utilisateur;

/** Factures de l'organisation : administrateurs et facturation, uniquement celles de leur organisation. */
class FacturePolicy
{
    public function viewAny(Utilisateur $acteur): bool
    {
        return $acteur->gereAbonnement();
    }

    public function view(Utilisateur $acteur, Facture $facture): bool
    {
        return $acteur->gereAbonnement() && $acteur->organisation_id === $facture->organisation_id;
    }
}
