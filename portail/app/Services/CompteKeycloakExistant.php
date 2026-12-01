<?php

namespace App\Services;

use RuntimeException;

/** L'adresse e-mail est déjà utilisée par un compte Keycloak. */
class CompteKeycloakExistant extends RuntimeException {}
