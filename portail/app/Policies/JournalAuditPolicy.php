<?php

namespace App\Policies;

use App\Models\Utilisateur;

/** Journal d'audit (F-50) : administrateurs de l'organisation uniquement. */
class JournalAuditPolicy
{
    public function viewAny(Utilisateur $acteur): bool
    {
        return $acteur->estAdminOrganisation();
    }
}
