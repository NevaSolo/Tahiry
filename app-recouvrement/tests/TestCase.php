<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected const PORTAIL = 'http://localhost:8100';

    protected function setUp(): void
    {
        parent::setUp();

        // Aucun test ne doit appeler un vrai serveur (Keycloak, portail) : tout appel HTTP doit être simulé
        Http::preventStrayRequests();
    }

    /** JWT non signé contenant $contenu (suffisant : l'outil lit les jetons reçus directement de Keycloak). */
    protected function jwt(array $contenu): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"RS256","typ":"JWT"}').'.'.$b64(json_encode($contenu)).'.signature';
    }

    /** Session d'un utilisateur connecté à l'outil (comme après le retour de Keycloak). */
    protected function sessionConnectee(array $surcharge = []): array
    {
        return array_replace_recursive([
            'utilisateur' => [
                'identifiant' => 'sub-hery',
                'nom' => 'Hery Rakoto',
                'email' => 'hery@exemple.mg',
                'organisations' => ['imf-fanilo'],
                'roles' => ['administrateur'],
            ],
            'keycloak' => [
                'access_token' => 'jeton-acces-hery',
                'expire_le' => time() + 300,
                'id_token' => 'jeton-id-hery',
                'sid' => 'session-123',
            ],
        ], $surcharge);
    }

    /**
     * Simule GET /api/me/apps du portail.
     *
     * @param  string|null  $etatRecouvrement  état de l'outil Recouvrement pour l'utilisateur (actif, sans_acces, non_souscrit)
     */
    protected function simulerPortail(?string $etatRecouvrement = 'actif', int $statut = 200): void
    {
        Http::fake([
            self::PORTAIL.'/api/me/apps' => $statut === 200
                ? Http::response([
                    'donnees' => [
                        ['code' => 'recouvrement', 'sigle' => 'RC', 'nom' => 'Recouvrement', 'couleur' => '#ea580c',
                            'etat' => $etatRecouvrement, 'ouvrable' => $etatRecouvrement === 'actif',
                            'role' => $etatRecouvrement === 'actif' ? 'administrateur' : null,
                            'url' => self::PORTAIL.'/outils/recouvrement/ouvrir'],
                        ['code' => 'kyc', 'sigle' => 'KY', 'nom' => 'Conformité KYC', 'couleur' => '#7c3aed',
                            'etat' => 'non_souscrit', 'ouvrable' => false, 'role' => null, 'url' => self::PORTAIL.'?outil=kyc'],
                    ],
                    'portail' => self::PORTAIL,
                    'organisation' => 'IMF Fanilo',
                ])
                : Http::response(['message' => 'erreur'], $statut),
        ]);
    }
}
