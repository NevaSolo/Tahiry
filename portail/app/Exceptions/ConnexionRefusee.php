<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * L'utilisateur s'est authentifié dans Keycloak mais ne peut pas accéder au portail
 * (compte inconnu, désactivé, organisation suspendue…). Le message est affiché tel quel.
 */
class ConnexionRefusee extends RuntimeException
{
    public function __construct(string $message, public readonly string $motif)
    {
        parent::__construct($message);
    }
}
