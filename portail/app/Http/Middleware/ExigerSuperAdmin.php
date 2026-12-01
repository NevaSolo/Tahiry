<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Back-office éditeur (F-60 à F-64) : réservé aux super-administrateurs Tahiry. */
class ExigerSuperAdmin
{
    public function handle(Request $requete, Closure $suite): Response
    {
        abort_unless($requete->user()?->estSuperAdmin(), 403, 'Réservé à l’équipe Tahiry.');

        return $suite($requete);
    }
}
