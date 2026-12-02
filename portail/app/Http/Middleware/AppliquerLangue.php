<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue de l'interface (F-80) : celle choisie par l'utilisateur connecté (colonne « langue »),
 * sinon la langue par défaut (APP_LOCALE, français).
 */
class AppliquerLangue
{
    public function handle(Request $requete, Closure $suite): Response
    {
        $langue = $requete->user()?->langue;

        if ($langue && array_key_exists($langue, config('tahiry.langues'))) {
            app()->setLocale($langue);
            Carbon::setLocale($langue);
        }

        return $suite($requete);
    }
}
