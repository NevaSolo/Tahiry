<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\DroitsOrganisation;
use App\Services\VerificateurJetonKeycloak;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/organizations/{code}/entitlements (F-71) : droits d'une organisation, vérifiés par les outils.
 *
 * Deux appelants possibles, jeton Keycloak Bearer dans les deux cas :
 * - un utilisateur (jeton obtenu par un outil à la connexion) : uniquement sa propre organisation, tous ses outils ;
 *   l'équipe Tahiry (super-admin) peut interroger toute organisation ;
 * - le compte de service d'un outil (client_credentials) : toute organisation, mais la réponse ne porte que sur cet outil.
 */
class DroitsController extends Controller
{
    public function show(Request $requete, string $code, VerificateurJetonKeycloak $verificateur, DroitsOrganisation $droits): JsonResponse
    {
        $jeton = $requete->bearerToken();
        $contenu = $jeton ? $verificateur->verifier($jeton) : null;

        if (! $contenu) {
            return $this->refus(401, "Jeton d'accès absent, invalide ou expiré.");
        }

        $organisation = Organisation::where('code', $code)->first();
        $utilisateur = Utilisateur::with('organisation')->where('identifiant_keycloak', $contenu['sub'] ?? '')->first();
        $outil = null;

        if ($utilisateur) {
            if (! $utilisateur->estActif() || ! $utilisateur->organisation->estActive()) {
                return $this->refus(401, "Jeton d'accès absent, invalide ou expiré.");
            }
            // Pas d'indice sur l'existence des autres organisations : même réponse que « introuvable »
            if (! $utilisateur->estSuperAdmin() && $utilisateur->organisation->code !== $code) {
                return $this->refus(404, 'Organisation introuvable.');
            }
        } elseif ($this->estCompteDeService($contenu)) {
            $outil = Outil::where('client_oidc_id', $contenu['azp'])->first();
            if (! $outil) {
                return $this->refus(403, 'Ce client n’est associé à aucun outil du catalogue.');
            }
        } else {
            return $this->refus(401, "Jeton d'accès absent, invalide ou expiré.");
        }

        if (! $organisation) {
            return $this->refus(404, 'Organisation introuvable.');
        }

        return response()->json([
            'donnees' => $droits->calculer($organisation, $outil),
            'genere_le' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, max-age=60'); // un outil peut garder la réponse une minute
    }

    /** Jeton émis par Keycloak pour le compte de service d'un client (flux client_credentials). */
    private function estCompteDeService(array $contenu): bool
    {
        return str_starts_with((string) ($contenu['preferred_username'] ?? ''), 'service-account-')
            && ! empty($contenu['azp']);
    }

    private function refus(int $statut, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $statut);
    }
}
