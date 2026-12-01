<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use App\Jobs\SynchroniserUtilisateurKeycloak;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as UtilisateurSocialite;
use Tests\TestCase;

class ConnexionKeycloakTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $fanilo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake(); // la synchronisation déclenchée à la connexion est testée à part

        $this->fanilo = Organisation::create(['code' => 'imf-fanilo', 'nom' => 'IMF Fanilo', 'type' => 'imf']);
    }

    private function creerUtilisateur(array $attributs = []): Utilisateur
    {
        return Utilisateur::create($attributs + [
            'organisation_id' => $this->fanilo->id,
            'prenom' => 'Hery',
            'nom' => 'Rakoto',
            'email' => 'hery@exemple.mg',
            'role_portail' => 'admin_organisation',
        ]);
    }

    /** Simule le retour de Keycloak avec l'identité donnée. */
    private function simulerKeycloak(string $sub, string $email, array $organisations = ['imf-fanilo']): void
    {
        // Revendication « groupes » : chemins complets, avec aussi des groupes de rôles (ignorés pour l'organisation)
        $groupes = [...array_map(fn ($o) => "/organisations/{$o}", $organisations), '/roles-portail/utilisateur', '/outils/recouvrement/imf-fanilo'];
        $identite = (new UtilisateurSocialite)
            ->setRaw(['sub' => $sub, 'email' => $email, 'groupes' => $groupes])
            ->map(['id' => $sub, 'email' => $email]);
        $identite->setAccessTokenResponseBody(['id_token' => 'entete.'.rtrim(strtr(base64_encode(json_encode(['sid' => 'session-123'])), '+/', '-_'), '=').'.signature']);

        $fournisseur = Mockery::mock();
        $fournisseur->shouldReceive('enablePKCE')->andReturnSelf();
        $fournisseur->shouldReceive('user')->andReturn($identite);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($fournisseur);
    }

    public function test_un_visiteur_est_redirige_vers_la_connexion(): void
    {
        $this->get('/')->assertRedirect('/connexion');
    }

    public function test_la_connexion_envoie_vers_keycloak_avec_pkce(): void
    {
        $reponse = $this->get('/connexion');

        $reponse->assertRedirect();
        $url = $reponse->headers->get('Location');
        $this->assertStringStartsWith('http://localhost:8180/realms/tahiry/protocol/openid-connect/auth', $url);
        $this->assertStringContainsString('code_challenge_method=S256', $url);
        $this->assertStringContainsString('client_id=portail', $url);
    }

    public function test_premiere_connexion_rattache_le_compte_par_e_mail(): void
    {
        $hery = $this->creerUtilisateur();
        $this->simulerKeycloak('11111111-1111-1111-1111-111111111111', 'hery@exemple.mg');

        $this->get('/auth/keycloak/retour?code=abc&state=xyz')->assertRedirect(route('accueil'));

        $this->assertAuthenticatedAs($hery);
        $hery->refresh();
        $this->assertSame('11111111-1111-1111-1111-111111111111', $hery->identifiant_keycloak);
        $this->assertNotNull($hery->derniere_connexion_le);
        $this->assertSame('session-123', session('keycloak.sid'));
        $this->assertTrue(JournalAudit::where('action', 'connexion')->where('utilisateur_id', $hery->id)->exists());
        Queue::assertPushed(SynchroniserUtilisateurKeycloak::class, fn ($job) => $job->utilisateurId === $hery->id);
    }

    public function test_un_compte_inconnu_est_refuse_et_deconnecte_de_keycloak(): void
    {
        $this->simulerKeycloak('22222222-2222-2222-2222-222222222222', 'inconnu@exemple.mg');

        $reponse = $this->get('/auth/keycloak/retour?code=abc&state=xyz');

        $this->assertGuest();
        $this->assertStringContainsString('/protocol/openid-connect/logout', $reponse->headers->get('Location'));
        $this->assertTrue(JournalAudit::where('action', 'connexion_refusee')->exists());
    }

    public function test_un_compte_desactive_est_refuse(): void
    {
        $this->creerUtilisateur(['statut' => 'desactive']);
        $this->simulerKeycloak('33333333-3333-3333-3333-333333333333', 'hery@exemple.mg');

        $this->get('/auth/keycloak/retour?code=abc&state=xyz');

        $this->assertGuest();
    }

    public function test_seuls_les_groupes_organisations_comptent(): void
    {
        $this->assertSame(['imf-fanilo'], app(\App\Services\Keycloak::class)->organisations([
            '/organisations/imf-fanilo', '/roles-portail/admin_organisation', '/outils/recouvrement/imf-fanilo',
            '/organisations/imf-fanilo/sous-groupe', 'imf-fanilo', 42,
        ]));
    }

    public function test_une_organisation_differente_dans_le_jeton_est_refusee(): void
    {
        $this->creerUtilisateur();
        $this->simulerKeycloak('44444444-4444-4444-4444-444444444444', 'hery@exemple.mg', ['autre-organisation']);

        $this->get('/auth/keycloak/retour?code=abc&state=xyz');

        $this->assertGuest();
    }

    public function test_un_compte_deja_rattache_a_une_autre_identite_est_refuse(): void
    {
        $this->creerUtilisateur(['identifiant_keycloak' => '55555555-5555-5555-5555-555555555555']);
        $this->simulerKeycloak('66666666-6666-6666-6666-666666666666', 'hery@exemple.mg');

        $this->get('/auth/keycloak/retour?code=abc&state=xyz');

        $this->assertGuest();
    }

    public function test_un_utilisateur_connecte_desactive_entre_temps_perd_sa_session(): void
    {
        $hery = $this->creerUtilisateur();
        $this->actingAs($hery)->get('/')->assertOk();

        $hery->update(['statut' => 'desactive']);

        $this->actingAs($hery->fresh())->get('/')->assertRedirect(route('connexion.refusee'));
    }

    public function test_la_deconnexion_ferme_aussi_la_session_keycloak(): void
    {
        $hery = $this->creerUtilisateur();

        $reponse = $this->actingAs($hery)
            ->withSession(['keycloak' => ['id_token' => 'jeton-id', 'sid' => 'session-123']])
            ->post('/deconnexion');

        $this->assertGuest();
        $url = $reponse->headers->get('Location') ?? $reponse->headers->get('X-Inertia-Location');
        $this->assertStringContainsString('/protocol/openid-connect/logout', $url);
        $this->assertStringContainsString('id_token_hint=jeton-id', $url);
    }

    public function test_la_deconnexion_demandee_par_keycloak_ferme_la_session_du_portail(): void
    {
        $hery = $this->creerUtilisateur();

        $this->actingAs($hery)
            ->withSession(['keycloak' => ['id_token' => 'jeton-id', 'sid' => 'session-123']])
            ->get('/auth/deconnexion-sso?sid=session-123')
            ->assertOk();

        $this->assertGuest();
    }

    public function test_une_deconnexion_sso_pour_une_autre_session_est_ignoree(): void
    {
        $hery = $this->creerUtilisateur();

        $this->actingAs($hery)
            ->withSession(['keycloak' => ['id_token' => 'jeton-id', 'sid' => 'session-123']])
            ->get('/auth/deconnexion-sso?sid=autre-session')
            ->assertOk();

        $this->assertAuthenticatedAs($hery);
    }
}
