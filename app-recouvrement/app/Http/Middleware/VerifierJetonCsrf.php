<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Protection CSRF sans cookie « XSRF-TOKEN ».
 *
 * En développement, le portail et les outils partagent le domaine « localhost » (seul le port change),
 * donc les mêmes cookies : le cookie XSRF-TOKEN de l'outil écraserait celui du portail.
 * Cet outil n'utilise que des formulaires classiques (@csrf), le cookie lui est inutile.
 */
class VerifierJetonCsrf extends ValidateCsrfToken
{
    protected $addHttpCookie = false;
}
