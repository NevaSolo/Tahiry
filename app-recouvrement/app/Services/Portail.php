<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Appels à l'API du portail Tahiry avec le jeton d'accès Keycloak de l'utilisateur.
 * Le portail est la référence pour les abonnements et les accès aux outils.
 */
class Portail
{
    /**
     * Outils du catalogue avec leur état pour l'utilisateur (GET /api/me/apps).
     *
     * @return array<int, array<string, mixed>>|null null si le jeton est refusé (à renouveler)
     *
     * @throws RuntimeException si le portail est injoignable
     */
    public function outils(string $jetonAcces): ?array
    {
        $reponse = Http::withToken($jetonAcces)
            ->acceptJson()
            ->timeout(5)
            ->get(config('services.portail.url').'/api/me/apps');

        if ($reponse->status() === 401) {
            return null;
        }

        if (! $reponse->successful()) {
            Log::error('Portail : réponse inattendue de /api/me/apps', ['statut' => $reponse->status()]);
            throw new RuntimeException('Portail indisponible');
        }

        return $reponse->json('donnees', []);
    }

    /** Ligne de cet outil dans la réponse du portail. */
    public function cetOutil(array $outils): ?array
    {
        return collect($outils)->firstWhere('code', config('services.portail.code_outil'));
    }
}
