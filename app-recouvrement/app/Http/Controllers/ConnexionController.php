<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Connexion unique via Keycloak (client « app-recouvrement »).
 *
 * L'outil n'a pas de table d'utilisateurs : l'identité vient du jeton Keycloak et les droits du portail.
 * Si l'utilisateur est déjà connecté au portail, Keycloak le renvoie ici sans afficher de formulaire.
 */
class ConnexionController extends Controller
{
    public function rediriger(Request $requete): RedirectResponse
    {
        if ($requete->session()->has('utilisateur')) {
            return redirect()->route('accueil');
        }

        return Socialite::driver('keycloak')->enablePKCE()->scopes(['openid', 'profile', 'email'])->redirect();
    }

    public function retour(Request $requete): RedirectResponse|Response
    {
        if ($requete->filled('error')) {
            return response()->view('erreur', [
                'titre' => 'Connexion interrompue',
                'message' => 'La connexion a été interrompue. Veuillez réessayer depuis le portail.',
            ], 401);
        }

        try {
            $identite = Socialite::driver('keycloak')->enablePKCE()->user();
        } catch (InvalidStateException) {
            return redirect()->route('connexion');
        } catch (Throwable $e) {
            report($e);

            return response()->view('erreur', [
                'titre' => 'Service de connexion indisponible',
                'message' => 'Réessayez dans quelques instants.',
            ], 503);
        }

        $jetons = $identite->accessTokenResponseBody ?? [];
        $acces = $this->lireJeton($jetons['access_token'] ?? null);
        $idToken = $this->lireJeton($jetons['id_token'] ?? null);
        $clientId = config('services.keycloak.client_id');

        $requete->session()->regenerate();
        $requete->session()->forget('profil'); // relu auprès du portail à la première page
        $requete->session()->put([
            'utilisateur' => [
                'identifiant' => $identite->getId(),
                'nom' => $identite->getName(),
                'email' => $identite->getEmail(),
                // Revendication « groupes » (chemins complets) : seuls les groupes /organisations/<code> comptent
                'organisations' => array_values(array_map(
                    fn (string $g) => substr($g, strlen('/organisations/')),
                    array_filter($acces['groupes'] ?? [], fn ($g) => is_string($g) && str_starts_with($g, '/organisations/') && substr_count($g, '/') === 2),
                )),
                // Rôle dans CET outil, porté par le jeton (resource_access.app-recouvrement.roles)
                'roles' => $acces['resource_access'][$clientId]['roles'] ?? [],
            ],
            'keycloak' => [
                'access_token' => $jetons['access_token'] ?? null,
                'expire_le' => $acces['exp'] ?? 0,
                'id_token' => $jetons['id_token'] ?? null,
                'sid' => $idToken['sid'] ?? null,
            ],
        ]);

        return redirect()->intended(route('accueil'));
    }

    /** Déconnexion globale : ferme la session de l'outil puis celle de Keycloak (donc du portail). */
    public function deconnecter(Request $requete): RedirectResponse
    {
        $idToken = $requete->session()->get('keycloak.id_token');
        $requete->session()->invalidate();
        $requete->session()->regenerateToken();

        $url = rtrim(config('services.keycloak.base_url'), '/').'/realms/'.config('services.keycloak.realms')
            .'/protocol/openid-connect/logout?'.http_build_query(array_filter([
                'client_id' => config('services.keycloak.client_id'),
                'post_logout_redirect_uri' => config('services.portail.url').'/',
                'id_token_hint' => $idToken,
            ]));

        return redirect()->away($url);
    }

    /** Déconnexion déclenchée par Keycloak (depuis le portail ou un autre outil), dans une iframe. */
    public function deconnexionSso(Request $requete): Response
    {
        $sidSession = $requete->session()->get('keycloak.sid');
        $sidDemande = $requete->query('sid');

        if (! $sidDemande || ! $sidSession || hash_equals($sidSession, $sidDemande)) {
            $requete->session()->invalidate();
        }

        return response('', 200)->header('Cache-Control', 'no-store');
    }

    /** Contenu d'un JWT reçu directement de Keycloak par le serveur (pas de vérification de signature nécessaire ici). */
    private function lireJeton(?string $jwt): array
    {
        if (! $jwt || substr_count($jwt, '.') !== 2) {
            return [];
        }
        $partie = explode('.', $jwt)[1];

        return json_decode(base64_decode(strtr($partie, '-_', '+/').str_repeat('=', (4 - strlen($partie) % 4) % 4)) ?: '[]', true) ?: [];
    }
}
