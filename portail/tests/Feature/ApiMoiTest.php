<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * API /api/me et /api/me/apps, protégée par un jeton d'accès Keycloak.
 * Une clé RSA de test (tests/Fixtures) signe les jetons, sa partie publique est servie comme « clés du realm » via Http::fake.
 */
class ApiMoiTest extends TestCase
{
    use RefreshDatabase;

    private const SUB_HERY = '16e00ae5-f7bd-4cb2-843d-888f4889d37c';

    private string $clePrivee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Utilisateur::where('email', 'hery@exemple.mg')->update(['identifiant_keycloak' => self::SUB_HERY]);

        // Clé RSA réservée aux tests (aucune valeur en dehors de ce fichier de test)
        $this->clePrivee = file_get_contents(base_path('tests/Fixtures/cle-test-jwt.pem'));
        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->clePrivee));
        $b64url = fn (string $binaire) => rtrim(strtr(base64_encode($binaire), '+/', '-_'), '=');

        Http::fake([
            '*/protocol/openid-connect/certs' => Http::response(['keys' => [
                ['kid' => 'cle-test', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig',
                    'n' => $b64url($details['rsa']['n']), 'e' => $b64url($details['rsa']['e'])],
                // Clé de chiffrement publiée aussi par Keycloak : doit être ignorée
                ['kid' => 'cle-chiffrement', 'kty' => 'RSA', 'alg' => 'RSA-OAEP', 'use' => 'enc',
                    'n' => $b64url($details['rsa']['n']), 'e' => $b64url($details['rsa']['e'])],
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

    public function test_sans_jeton_l_api_repond_401_en_json(): void
    {
        $this->getJson('/api/me/apps')->assertStatus(401)->assertJsonPath('message', "Jeton d'accès absent, invalide ou expiré.");
        // Même sans en-tête Accept JSON : jamais de redirection vers la page de connexion
        $this->get('/api/me/apps')->assertStatus(401);
    }

    public function test_un_jeton_valide_donne_les_outils_de_l_utilisateur(): void
    {
        $reponse = $this->withToken($this->jeton())->getJson('/api/me/apps')->assertOk();

        $outils = collect($reponse->json('donnees'))->keyBy('code');
        $this->assertCount(7, $outils);
        $this->assertSame('actif', $outils['recouvrement']['etat']);
        $this->assertSame('administrateur', $outils['recouvrement']['role']);
        // Ouverture via le portail (journal d'audit), qui redirige ensuite vers l'outil
        $this->assertStringEndsWith('/outils/recouvrement/ouvrir', $outils['recouvrement']['url']);
        $this->assertSame('IMF Fanilo', $reponse->json('organisation'));
        $this->assertSame('non_souscrit', $outils['kyc']['etat']);
        // Outil non ouvrable : renvoie vers sa fiche dans le portail
        $this->assertStringContainsString('?outil=kyc', $outils['kyc']['url']);
    }

    public function test_profil(): void
    {
        $this->withToken($this->jeton())->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('donnees.email', 'hery@exemple.mg')
            ->assertJsonPath('donnees.organisation.code', 'imf-fanilo')
            ->assertJsonPath('donnees.organisation.agences', ['Agence Antsirabe', 'Siège'])
            ->assertJsonPath('donnees.organisation.adresse', \App\Models\Organisation::where('code', 'imf-fanilo')->value('adresse'))
            ->assertJsonPath('donnees.organisation.logo', false)
            ->assertJsonStructure(['donnees' => ['organisation' => ['telephone', 'email', 'nif', 'stat']]])
            ->assertJsonPath('donnees.agence', 'Siège');
    }

    public function test_logo_de_l_organisation_pour_les_outils(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        // Sans jeton : 401 ; sans logo : 404
        $this->getJson('/api/me/organisation/logo')->assertStatus(401);
        $this->withToken($this->jeton())->get('/api/me/organisation/logo')->assertNotFound();

        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/imf-fanilo/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        \App\Models\Organisation::where('code', 'imf-fanilo')->update(['chemin_logo' => 'logos/imf-fanilo/logo.png']);
        $this->app['auth']->forgetGuards(); // nouvelle requête : l'utilisateur (et son organisation) est relu

        $this->withToken($this->jeton())->getJson('/api/me')->assertJsonPath('donnees.organisation.logo', true);
        $this->withToken($this->jeton())->get('/api/me/organisation/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_jetons_refuses(): void
    {
        $refuses = [
            'expiré' => $this->jeton(['exp' => time() - 3600]),
            'autre émetteur' => $this->jeton(['iss' => 'http://pirate.local/realms/tahiry']),
            'application inconnue' => $this->jeton(['azp' => 'application-inconnue']),
            'jeton d\'identité' => $this->jeton(['typ' => 'ID']),
            'utilisateur inconnu' => $this->jeton(['sub' => '00000000-0000-0000-0000-000000000000']),
            'signature falsifiée' => substr($this->jeton(), 0, -4).'abcd',
        ];

        foreach ($refuses as $cas => $jeton) {
            $this->withToken($jeton)->getJson('/api/me/apps')->assertStatus(401, "Cas : {$cas}");
        }
    }

    public function test_utilisateur_desactive_refuse(): void
    {
        Utilisateur::where('email', 'hery@exemple.mg')->update(['statut' => 'desactive']);

        $this->withToken($this->jeton())->getJson('/api/me/apps')->assertStatus(401);
    }
}
