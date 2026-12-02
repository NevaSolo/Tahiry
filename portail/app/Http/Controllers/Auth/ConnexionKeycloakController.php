<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RattacherUtilisateurKeycloak;
use App\Exceptions\ConnexionRefusee;
use App\Http\Controllers\Controller;
use App\Models\JournalAudit;
use App\Services\Keycloak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response as ReponseHttp;
use Throwable;

/**
 * Connexion unique via Keycloak (OpenID Connect, code d'autorisation + PKCE).
 */
class ConnexionKeycloakController extends Controller
{
    public function __construct(private readonly Keycloak $keycloak) {}

    /** Envoie l'utilisateur vers la page de connexion Keycloak. */
    public function rediriger(): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('accueil');
        }

        return Socialite::driver('keycloak')
            ->enablePKCE()
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    /** Retour de Keycloak : échange du code, rattachement de l'utilisateur, ouverture de la session. */
    public function retour(Request $requete, RattacherUtilisateurKeycloak $rattacher): RedirectResponse
    {
        if ($requete->filled('error')) {
            // Ex. l'utilisateur a annulé, ou Keycloak a refusé la demande
            Log::warning('Retour Keycloak en erreur', $requete->only('error', 'error_description'));

            return redirect()->route('connexion.refusee')
                ->with('erreur', __('La connexion a été interrompue. Veuillez réessayer.'));
        }

        try {
            $identite = Socialite::driver('keycloak')->enablePKCE()->user();
        } catch (InvalidStateException) {
            // Session expirée ou lien de retour rejoué : on relance simplement la connexion
            return redirect()->route('login');
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('connexion.refusee')
                ->with('erreur', __('Le service de connexion ne répond pas correctement. Réessayez dans quelques instants.'));
        }

        $jetons = $identite->accessTokenResponseBody ?? [];
        $idToken = $jetons['id_token'] ?? null;
        $contenuIdToken = $this->keycloak->lireJeton($idToken);

        try {
            $utilisateur = $rattacher->executer(
                $identite->getId(),
                $identite->getEmail(),
                $this->keycloak->organisations((array) ($identite->user['groupes'] ?? $contenuIdToken['groupes'] ?? [])),
            );
        } catch (ConnexionRefusee $refus) {
            // Ferme aussi la session Keycloak, sinon l'utilisateur serait reconnecté en boucle
            $requete->session()->flash('erreur', $refus->getMessage());

            return redirect()->away(
                $this->keycloak->urlDeconnexion($idToken, route('connexion.refusee')),
            );
        }

        Auth::login($utilisateur);
        $requete->session()->regenerate();

        // Conservés pour la déconnexion globale
        $requete->session()->put('keycloak', [
            'id_token' => $idToken,
            'sid' => $contenuIdToken['sid'] ?? null,
        ]);

        return redirect()->intended(route('accueil'));
    }

    /** Déconnexion demandée depuis le portail : ferme la session locale puis la session Keycloak. */
    public function deconnecter(Request $requete): ReponseHttp
    {
        $idToken = $requete->session()->get('keycloak.id_token');

        if ($utilisateur = $requete->user()) {
            JournalAudit::consigner('deconnexion', $utilisateur);
        }

        Auth::logout();
        $requete->session()->invalidate();
        $requete->session()->regenerateToken();

        // Inertia::location force une navigation complète du navigateur vers Keycloak
        return Inertia::location($this->keycloak->urlDeconnexion($idToken, route('accueil')));
    }

    /**
     * Déconnexion déclenchée par Keycloak (déconnexion depuis un autre outil).
     * Keycloak charge cette adresse dans une iframe invisible, avec l'identifiant de session « sid ».
     */
    public function deconnexionSso(Request $requete): Response
    {
        $sidSession = $requete->session()->get('keycloak.sid');
        $sidDemande = $requete->query('sid');

        if (Auth::check() && (! $sidDemande || ! $sidSession || hash_equals($sidSession, $sidDemande))) {
            JournalAudit::consigner('deconnexion_sso', $requete->user());
            Auth::logout();
            $requete->session()->invalidate();
        }

        return response('', 200)->header('Cache-Control', 'no-store');
    }

    /** Page affichée quand la connexion est impossible. */
    public function refusee(Request $requete): \Inertia\Response
    {
        return Inertia::render('Auth/ConnexionRefusee', [
            'message' => $requete->session()->get('erreur')
                ?? 'Vous avez été déconnecté. Vous pouvez vous reconnecter.',
        ]);
    }
}
