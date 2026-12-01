<?php

namespace App\Services;

/**
 * Petites fonctions autour de Keycloak qui ne relèvent pas de Socialite.
 */
class Keycloak
{
    public function urlRealm(): string
    {
        return rtrim(config('services.keycloak.base_url'), '/').'/realms/'.config('services.keycloak.realms');
    }

    /**
     * Adresse de déconnexion globale (fin de la session Keycloak, donc de tous les outils).
     * Avec id_token_hint, Keycloak ne demande pas de confirmation.
     */
    public function urlDeconnexion(?string $idToken, string $redirection): string
    {
        $parametres = array_filter([
            'client_id' => config('services.keycloak.client_id'),
            'post_logout_redirect_uri' => $redirection,
            'id_token_hint' => $idToken,
        ]);

        return $this->urlRealm().'/protocol/openid-connect/logout?'.http_build_query($parametres);
    }

    /**
     * Codes des organisations à partir de la revendication « groupes » (chemins complets des groupes Keycloak).
     * Seuls les groupes /organisations/<code> comptent : les groupes de rôles sont ignorés.
     *
     * @param  array<int, string>  $groupes  ex. ['/organisations/imf-fanilo', '/outils/recouvrement/agent']
     * @return array<int, string> ex. ['imf-fanilo']
     */
    public function organisations(array $groupes): array
    {
        return array_values(array_map(
            fn (string $chemin) => substr($chemin, strlen('/organisations/')),
            array_filter($groupes, fn ($chemin) => is_string($chemin)
                && str_starts_with($chemin, '/organisations/')
                && substr_count($chemin, '/') === 2),
        ));
    }

    /**
     * Lit le contenu d'un jeton JWT sans vérifier sa signature.
     *
     * À n'utiliser que pour un jeton reçu directement de Keycloak par le serveur
     * (échange du code d'autorisation), jamais pour un jeton fourni par le navigateur.
     */
    public function lireJeton(?string $jwt): array
    {
        if (! $jwt || substr_count($jwt, '.') !== 2) {
            return [];
        }

        $contenu = explode('.', $jwt)[1];
        $json = base64_decode(strtr($contenu, '-_', '+/').str_repeat('=', (4 - strlen($contenu) % 4) % 4));

        return json_decode($json ?: '[]', true) ?: [];
    }
}
