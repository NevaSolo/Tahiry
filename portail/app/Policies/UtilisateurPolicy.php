<?php

namespace App\Policies;

use App\Models\Utilisateur;

/**
 * Gestion des utilisateurs d'une organisation (exigences F-20 à F-23).
 * Un administrateur d'organisation ne gère que les comptes de SON organisation.
 */
class UtilisateurPolicy
{
    /** Accès à l'écran Utilisateurs. */
    public function viewAny(Utilisateur $acteur): bool
    {
        return $acteur->estAdminOrganisation();
    }

    /** Modification des rôles, des accès et du statut d'un compte. */
    public function update(Utilisateur $acteur, Utilisateur $cible): bool
    {
        if (! $acteur->estAdminOrganisation() || $acteur->organisation_id !== $cible->organisation_id) {
            return false;
        }

        // Un compte de l'éditeur (super-admin) n'est modifiable que par un super-admin
        return ! $cible->estSuperAdmin() || $acteur->estSuperAdmin();
    }
}
