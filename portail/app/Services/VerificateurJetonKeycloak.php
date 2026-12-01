<?php

namespace App\Services;

use App\Models\Outil;
use App\Models\Utilisateur;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vérifie un jeton d'accès Keycloak présenté à l'API du portail (en-tête Authorization: Bearer …)
 * et renvoie l'utilisateur local correspondant.
 *
 * Contrôles : signature (clés publiques du realm), expiration, émetteur, type « Bearer »,
 * application émettrice connue (portail ou outil du catalogue), utilisateur et organisation actifs.
 */
class VerificateurJetonKeycloak
{
    private const CLE_CACHE_JWKS = 'keycloak.jwks';

    public function __construct(private readonly Keycloak $keycloak) {}

    public function utilisateurDepuis(?string $jeton): ?Utilisateur
    {
        if (! $jeton) {
            return null;
        }

        $contenu = $this->verifier($jeton);

        if (! $contenu) {
            return null;
        }

        $utilisateur = Utilisateur::with('organisation')->where('identifiant_keycloak', $contenu['sub'] ?? '')->first();

        if (! $utilisateur || ! $utilisateur->estActif() || ! $utilisateur->organisation->estActive()) {
            return null;
        }

        return $utilisateur;
    }

    /** @return array<string, mixed>|null contenu du jeton s'il est valide */
    public function verifier(string $jeton): ?array
    {
        try {
            JWT::$leeway = 30; // tolérance d'horloge entre serveurs (secondes)
            $contenu = (array) JWT::decode($jeton, $this->cles());
        } catch (Throwable $e) {
            // Clé inconnue : Keycloak a peut-être changé de clé, on recharge une fois
            if (str_contains($e->getMessage(), '"kid"')) {
                Cache::forget(self::CLE_CACHE_JWKS);
                try {
                    $contenu = (array) JWT::decode($jeton, $this->cles());
                } catch (Throwable) {
                    return null;
                }
            } else {
                return null;
            }
        }

        if (($contenu['iss'] ?? null) !== $this->keycloak->urlRealm()) {
            return null;
        }

        if (strcasecmp((string) ($contenu['typ'] ?? ''), 'Bearer') !== 0) {
            return null;
        }

        if (! in_array($contenu['azp'] ?? null, $this->applicationsAutorisees(), true)) {
            return null;
        }

        return $contenu;
    }

    /** Clés publiques de signature du realm, mises en cache une heure. */
    private function cles(): array
    {
        $jwks = Cache::remember(self::CLE_CACHE_JWKS, 3600, function () {
            $reponse = Http::timeout(5)->get($this->keycloak->urlRealm().'/protocol/openid-connect/certs');

            if (! $reponse->successful()) {
                Log::error('Impossible de récupérer les clés publiques Keycloak', ['statut' => $reponse->status()]);
                throw new \RuntimeException('Clés Keycloak indisponibles');
            }

            return $reponse->json();
        });

        // Ne garder que les clés de signature (Keycloak publie aussi une clé de chiffrement)
        $jwks['keys'] = array_values(array_filter(
            $jwks['keys'] ?? [],
            fn (array $cle) => ($cle['use'] ?? 'sig') === 'sig',
        ));

        return JWK::parseKeySet($jwks, 'RS256');
    }

    /** @return array<int, string> clients Keycloak dont les jetons sont acceptés */
    private function applicationsAutorisees(): array
    {
        return Cache::remember('keycloak.clients_autorises', 300, fn () => array_values(array_filter([
            config('services.keycloak.client_id'),
            ...Outil::whereNotNull('client_oidc_id')->pluck('client_oidc_id')->all(),
        ])));
    }
}
