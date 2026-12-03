<?php

namespace Tests;

use App\Models\Debiteur;
use App\Models\Dossier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const PORTAIL = 'http://localhost:8100';

    protected const AGENCES = ['Agence Antsirabe', 'Siège'];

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
     * Simule le portail : GET /api/me/apps (droits) et GET /api/me (profil, agences).
     *
     * @param  string|null  $etatRecouvrement  état de l'outil Recouvrement pour l'utilisateur (actif, sans_acces, non_souscrit)
     */
    protected function simulerPortail(?string $etatRecouvrement = 'actif', int $statut = 200, string $role = 'administrateur', ?string $agence = 'Siège'): void
    {
        // Réponses lues au moment de l'appel : un test peut changer de personne ou de rôle entre deux requêtes
        $this->portailSimule = compact('etatRecouvrement', 'statut', 'role', 'agence');
        if ($this->portailEnPlace) {
            return;
        }
        $this->portailEnPlace = true;

        Http::fake([
            self::PORTAIL.'/api/me/apps' => function () {
                ['etatRecouvrement' => $etat, 'statut' => $statut, 'role' => $role] = $this->portailSimule;

                return $statut === 200
                    ? Http::response([
                        'donnees' => [
                            ['code' => 'recouvrement', 'sigle' => 'RC', 'nom' => 'Recouvrement', 'couleur' => '#ea580c',
                                'etat' => $etat, 'ouvrable' => $etat === 'actif',
                                'role' => $etat === 'actif' ? $role : null,
                                'url' => self::PORTAIL.'/outils/recouvrement/ouvrir'],
                            ['code' => 'kyc', 'sigle' => 'KY', 'nom' => 'Conformité KYC', 'couleur' => '#7c3aed',
                                'etat' => 'non_souscrit', 'ouvrable' => false, 'role' => null, 'url' => self::PORTAIL.'?outil=kyc'],
                        ],
                        'portail' => self::PORTAIL,
                        'organisation' => 'IMF Fanilo',
                    ])
                    : Http::response(['message' => 'erreur'], $statut);
            },
            self::PORTAIL.'/api/me' => fn () => Http::response(['donnees' => [
                'id' => 1, 'prenom' => 'Hery', 'nom' => 'Rakoto', 'email' => 'hery@exemple.mg', 'rolePortail' => 'admin_organisation',
                'organisation' => ['code' => 'imf-fanilo', 'nom' => 'IMF Fanilo', 'fuseauHoraire' => 'Indian/Antananarivo', 'agences' => self::AGENCES],
                'agence' => $this->portailSimule['agence'],
                'langue' => $this->langue,
            ]]),
        ]);
    }

    private array $portailSimule = [];

    /** Langue de la personne connectée, renvoyée par le portail simulé (fr ou mg). */
    protected string $langue = 'fr';

    private bool $portailEnPlace = false;

    /**
     * Personne connectée avec un rôle dans l'outil (le portail est simulé en conséquence).
     *
     * @return $this
     */
    protected function connecte(string $role = 'administrateur', ?string $agence = 'Siège', string $identifiant = 'sub-hery', string $nom = 'Hery Rakoto', string $email = 'hery@exemple.mg'): static
    {
        $this->simulerPortail('actif', role: $role, agence: $agence);

        // Profil relu auprès du portail à chaque requête (comme à la connexion)
        return $this->withSession($this->sessionConnectee(['utilisateur' => [
            'identifiant' => $identifiant, 'nom' => $nom, 'email' => $email, 'roles' => [$role],
        ]]) + ['profil' => null]);
    }

    /** Dossier en cours, impayé de 500 000 Ar depuis 45 jours, agence Siège (attributs modifiables). */
    protected function dossier(array $attributs = [], array $debiteur = []): Dossier
    {
        static $n = 0;
        $n++;
        $client = Debiteur::create($debiteur + [
            'organisation' => $attributs['organisation'] ?? 'imf-fanilo',
            'numero_client' => 'CL-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'nom' => 'Client '.$n,
            'telephone' => '034 00 000 '.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
        ]);

        return Dossier::create($attributs + [
            'organisation' => 'imf-fanilo',
            'debiteur_id' => $client->id,
            'numero_pret' => 'PR-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'agence' => 'Siège',
            'impaye_capital' => 400000,
            'impaye_interets' => 80000,
            'impaye_penalites' => 20000,
            'montant_impaye' => 500000,
            'date_premier_impaye' => now()->subDays(45)->toDateString(),
            'origine' => Dossier::ORIGINE_IMPORT,
        ]);
    }
}
