<?php

namespace App\Http\Controllers;

use App\Models\Utilisateur;
use App\Services\DoubleAuthentification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as RedirectionSymfony;
use Throwable;

/** Sécurité du compte : double authentification (F-03). */
class SecuriteCompteController extends Controller
{
    public function __construct(private readonly DoubleAuthentification $deuxFacteurs) {}

    public function index(Request $requete): Response
    {
        try {
            $etat = $this->deuxFacteurs->etat($requete->user());
        } catch (Throwable $e) {
            report($e);
            $etat = null; // Keycloak injoignable : la page s'affiche quand même, avec un message
        }

        return Inertia::render('Compte/Securite', ['deuxFacteurs' => $etat]);
    }

    /**
     * Activation (ou remplacement d'appareil) : la configuration se fait sur la page Keycloak
     * (action « CONFIGURE_TOTP » demandée par l'application), puis retour sur cette page.
     */
    public function activer(Request $requete): RedirectionSymfony
    {
        return $this->actionKeycloak($requete, 'CONFIGURE_TOTP');
    }

    /** Changer son mot de passe : sur la page Keycloak (le portail ne manipule jamais les mots de passe). */
    public function motDePasse(Request $requete): RedirectionSymfony
    {
        return $this->actionKeycloak($requete, 'UPDATE_PASSWORD');
    }

    /** Action demandée par l'application à Keycloak (« kc_action »), puis retour sur la page Sécurité. */
    private function actionKeycloak(Request $requete, string $action): RedirectionSymfony
    {
        $requete->session()->put('url.intended', route('compte.securite'));

        return Socialite::driver('keycloak')
            ->enablePKCE()
            ->scopes(['openid', 'profile', 'email'])
            ->with(['kc_action' => $action])
            ->redirect();
    }

    /** Remplacer son appareil : retire l'actuel puis lance la configuration d'un nouveau. */
    public function remplacer(Request $requete): RedirectionSymfony
    {
        $this->deuxFacteurs->retirer($requete->user(), $requete->user());

        // Requête Inertia : navigation complète vers Keycloak
        return Inertia::location($this->activer($requete)->getTargetUrl());
    }

    /** Retirer sa double authentification (uniquement si elle n'est pas obligatoire pour son rôle). */
    public function retirer(Request $requete): RedirectResponse
    {
        $utilisateur = $requete->user();

        if ($this->deuxFacteurs->estObligatoire($utilisateur)) {
            return back()->with('erreur', __('La double authentification est obligatoire pour votre rôle : vous pouvez seulement remplacer votre appareil.'));
        }

        $this->deuxFacteurs->retirer($utilisateur, $utilisateur);

        return back()->with('succes', __('La double authentification est retirée de votre compte.'));
    }

    /** État de la double authentification d'un utilisateur de l'organisation (panneau « Modifier l'utilisateur »). */
    public function etatUtilisateur(Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('update', $utilisateur);

        try {
            return response()->json($this->deuxFacteurs->etat($utilisateur));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Service de connexion injoignable.'], 503);
        }
    }

    /** Réinitialisation par un administrateur (téléphone perdu ou changé). */
    public function reinitialiser(Request $requete, Utilisateur $utilisateur): RedirectResponse
    {
        Gate::authorize('update', $utilisateur);

        $nombre = $this->deuxFacteurs->retirer($requete->user(), $utilisateur, parUnAdministrateur: true);

        $parametres = ['nom' => $utilisateur->nom_complet];

        return back()->with('succes', match (true) {
            $nombre === 0 => __(":nom n'avait pas de double authentification configurée.", $parametres),
            $this->deuxFacteurs->estObligatoire($utilisateur) => __('Double authentification de :nom réinitialisée. Une nouvelle configuration lui sera demandée à sa prochaine connexion.', $parametres),
            default => __('Double authentification de :nom réinitialisée.', $parametres),
        });
    }
}
