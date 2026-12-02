<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** API de droits GET /api/organizations/{code}/entitlements (F-71). */
class ApiDroitsTest extends TestCase
{
    use RefreshDatabase;

    private const SUB_HERY = '16e00ae5-f7bd-4cb2-843d-888f4889d37c';
    private const SUB_ADMIN = '2a1b0c9d-0000-4000-8000-00000000a0a0';
    private const SUB_SERVICE = '7f7f7f7f-0000-4000-8000-0000000005e5';

    private string $clePrivee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Utilisateur::where('email', 'hery@exemple.mg')->update(['identifiant_keycloak' => self::SUB_HERY]);
        Utilisateur::where('email', 'admin@tahiry.local')->update(['identifiant_keycloak' => self::SUB_ADMIN]);

        $this->clePrivee = file_get_contents(base_path('tests/Fixtures/cle-test-jwt.pem'));
        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->clePrivee));
        $b64url = fn (string $binaire) => rtrim(strtr(base64_encode($binaire), '+/', '-_'), '=');

        Http::fake([
            '*/protocol/openid-connect/certs' => Http::response(['keys' => [
                ['kid' => 'cle-test', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64url($details['rsa']['n']), 'e' => $b64url($details['rsa']['e'])],
            ]]),
        ]);
    }

    private function jeton(array $surcharge = []): string
    {
        return JWT::encode($surcharge + [
            'iss' => 'http://localhost:8180/realms/tahiry',
            'sub' => self::SUB_HERY,
            'azp' => 'app-recouvrement',
            'typ' => 'Bearer',
            'iat' => time(),
            'exp' => time() + 300,
        ], $this->clePrivee, 'RS256', 'cle-test');
    }

    /** Jeton du compte de service d'un outil (flux client_credentials). */
    private function jetonService(string $client = 'app-recouvrement'): string
    {
        return $this->jeton(['sub' => self::SUB_SERVICE, 'azp' => $client, 'preferred_username' => "service-account-{$client}"]);
    }

    private function appeler(string $code, ?string $jeton)
    {
        return $this->withHeaders($jeton ? ['Authorization' => "Bearer {$jeton}"] : [])->getJson("/api/organizations/{$code}/entitlements");
    }

    public function test_sans_jeton_ou_jeton_invalide(): void
    {
        $this->appeler('imf-fanilo', null)->assertStatus(401);
        $this->appeler('imf-fanilo', $this->jeton(['exp' => time() - 3600]))->assertStatus(401);
        $this->appeler('imf-fanilo', $this->jeton(['azp' => 'client-inconnu']))->assertStatus(401);
        $this->appeler('imf-fanilo', $this->jeton(['sub' => 'personne-inconnue']))->assertStatus(401);
    }

    public function test_un_utilisateur_voit_les_droits_de_son_organisation(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();
        $abonnement = $fanilo->abonnementEnVigueur;
        $inclus = $abonnement->offre->outils->pluck('code')->sort()->values()->all();

        $reponse = $this->appeler('imf-fanilo', $this->jeton())
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, private')
            ->assertJsonPath('donnees.organisation.code', 'imf-fanilo')
            ->assertJsonPath('donnees.acces_ouvert', true)
            ->assertJsonPath('donnees.abonnement.offre.code', $abonnement->offre->code)
            ->assertJsonPath('donnees.abonnement.fin_le', $abonnement->fin_le->toDateString())
            ->assertJsonPath('donnees.limites.utilisateurs_max', $abonnement->limiteUtilisateurs())
            ->assertJsonStructure(['donnees' => ['limites' => ['utilisateurs_occupes', 'utilisateurs_disponibles'], 'outils' => [['code', 'souscrit', 'acces_ouvert', 'roles']]], 'genere_le']);

        // Seuls les outils souscrits, aucun secret
        $this->assertSame($inclus, collect($reponse->json('donnees.outils'))->pluck('code')->sort()->values()->all());
        $this->assertStringNotContainsString('secret', $reponse->getContent());
    }

    public function test_un_utilisateur_ne_voit_pas_une_autre_organisation(): void
    {
        Organisation::create(['code' => 'imf-autre', 'nom' => 'IMF Autre', 'type' => 'imf', 'statut' => 'actif']);

        $this->appeler('imf-autre', $this->jeton())->assertStatus(404)->assertJsonPath('message', 'Organisation introuvable.');
        $this->appeler('organisation-inexistante', $this->jeton())->assertStatus(404);
    }

    public function test_l_equipe_tahiry_voit_toute_organisation(): void
    {
        $this->appeler('imf-fanilo', $this->jeton(['sub' => self::SUB_ADMIN]))->assertOk()->assertJsonPath('donnees.organisation.code', 'imf-fanilo');
    }

    public function test_compte_de_service_d_un_outil_limite_a_cet_outil(): void
    {
        $reponse = $this->appeler('imf-fanilo', $this->jetonService())
            ->assertOk()
            ->assertJsonCount(1, 'donnees.outils')
            ->assertJsonPath('donnees.outils.0.code', 'recouvrement')
            ->assertJsonPath('donnees.outils.0.souscrit', true)
            ->assertJsonPath('donnees.acces_ouvert', true);

        // Un outil non souscrit par l'organisation : réponse claire, accès fermé
        $kyc = Outil::where('code', 'kyc')->firstOrFail();
        $kyc->update(['client_oidc_id' => 'app-kyc']);
        \Cache::forget('keycloak.clients_autorises');

        $this->appeler('imf-fanilo', $this->jetonService('app-kyc'))
            ->assertOk()
            ->assertJsonPath('donnees.outils.0.code', 'kyc')
            ->assertJsonPath('donnees.outils.0.souscrit', false)
            ->assertJsonPath('donnees.acces_ouvert', false);
    }

    public function test_organisation_suspendue_ou_sans_abonnement_acces_ferme(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();
        $fanilo->update(['statut' => 'suspendu']);

        $this->appeler('imf-fanilo', $this->jetonService())
            ->assertOk()
            ->assertJsonPath('donnees.organisation.statut', 'suspendu')
            ->assertJsonPath('donnees.acces_ouvert', false)
            ->assertJsonPath('donnees.outils.0.acces_ouvert', false);

        // Les utilisateurs d'une organisation suspendue n'ont plus accès à l'API
        $this->appeler('imf-fanilo', $this->jeton())->assertStatus(401);

        $nouvelle = Organisation::create(['code' => 'imf-nouvelle', 'nom' => 'IMF Nouvelle', 'type' => 'imf', 'statut' => 'actif']);
        $this->appeler('imf-nouvelle', $this->jetonService())
            ->assertOk()
            ->assertJsonPath('donnees.abonnement', null)
            ->assertJsonPath('donnees.acces_ouvert', false)
            ->assertJsonPath('donnees.limites.utilisateurs_max', null);
    }
}
