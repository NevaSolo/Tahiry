<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coupe la session si l'utilisateur ou son organisation a été désactivé pendant qu'il était connecté
 * (exigence F-23 : effet immédiat de la désactivation).
 */
class VerifierCompteActif
{
    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();

        if ($utilisateur && (! $utilisateur->estActif() || ! $utilisateur->organisation?->estActive())) {
            Auth::logout();
            $requete->session()->invalidate();
            $requete->session()->regenerateToken();

            return redirect()->route('connexion.refusee')
                ->with('erreur', __("Votre accès a été désactivé. Contactez l'administrateur de votre organisation."));
        }

        return $suite($requete);
    }
}
