<?php

namespace Tests\Feature;

use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as UtilisateurSocialite;
use Tests\TestCase;

/** Connexion unique de l'outil Recouvrement via Keycloak. */
class ConnexionTest extends TestCase
{
    /** Simule le retour de Keycloak avec les jetons de Hery. */
    private function simulerRetourKeycloak(array $acces = []): void
    {
        $identite = (new UtilisateurSocialite)
            ->setRaw(['sub' => 'sub-hery', 'email' => 'hery@exemple.mg', 'name' => 'Hery Rakoto'])
            ->map(['id' => 'sub-hery', 'email' => 'hery@exemple.mg', 'name' => 'Hery Rakoto']);

        $identite->setAccessTokenResponseBody([
            'access_token' => $this->jwt($acces + [
                'exp' => time() + 300,
                // Revendication « groupes » : chemins complets, organisation ET groupes de rôles
                'groupes' => ['/organisations/imf-fanilo', '/roles-portail/admin_organisation', '/outils/recouvrement/administrateur'],
                'resource_access' => ['app-recouvrement' => ['roles' => ['administrateur']], 'account' => ['roles' => ['view-profile']]],
            ]),
            'id_token' => $this->jwt(['sid' => 'session-123']),
        ]);

        $fournisseur = Mockery::mock();
        $fournisseur->shouldReceive('enablePKCE')->andReturnSelf();
        $fournisseur->shouldReceive('user')->andReturn($identite);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($fournisseur);
    }

    public function test_un_visiteur_est_envoye_vers_la_connexion(): void
    {
        $this->get('/')->assertRedirect('/connexion');
    }

    public function test_la_connexion_envoie_vers_keycloak_avec_le_client_de_l_outil_et_pkce(): void
    {
        $url = $this->get('/connexion')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('http://localhost:8180/realms/tahiry/protocol/openid-connect/auth', $url);
        $this->assertStringContainsString('client_id=app-recouvrement', $url);
        $this->assertStringContainsString('code_challenge_method=S256', $url);
    }

    public function test_un_utilisateur_deja_connecte_n_est_pas_renvoye_vers_keycloak(): void
    {
        $this->withSession($this->sessionConnectee())->get('/connexion')->assertRedirect(route('accueil'));
    }

    public function test_le_retour_de_keycloak_ouvre_la_session(): void
    {
        $this->simulerRetourKeycloak();

        $this->get('/auth/keycloak/retour?code=abc&state=xyz')->assertRedirect(route('accueil'));

        $this->assertSame('Hery Rakoto', session('utilisateur.nom'));
        $this->assertSame(['administrateur'], session('utilisateur.roles'), 'seuls les rôles de CET outil sont retenus');
        $this->assertSame(['imf-fanilo'], session('utilisateur.organisations'), 'seuls les groupes /organisations/ comptent');
        $this->assertSame('session-123', session('keycloak.sid'));
        $this->assertNotEmpty(session('keycloak.access_token'));
        $this->assertGreaterThan(time(), session('keycloak.expire_le'));
    }

    public function test_le_retour_ramene_a_la_page_demandee(): void
    {
        $this->simulerRetourKeycloak();

        $this->withSession(['url.intended' => 'http://localhost:8101/?page=2'])
            ->get('/auth/keycloak/retour?code=abc&state=xyz')
            ->assertRedirect('http://localhost:8101/?page=2');
    }

    public function test_un_retour_en_erreur_affiche_une_page_explicite(): void
    {
        $this->get('/auth/keycloak/retour?error=access_denied')
            ->assertStatus(401)
            ->assertSee('Connexion interrompue');
    }

    public function test_un_lien_de_retour_rejoue_relance_la_connexion(): void
    {
        $fournisseur = Mockery::mock();
        $fournisseur->shouldReceive('enablePKCE')->andReturnSelf();
        $fournisseur->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($fournisseur);

        $this->get('/auth/keycloak/retour?code=ancien&state=perime')->assertRedirect('/connexion');
    }

    public function test_keycloak_injoignable_affiche_une_page_503(): void
    {
        $fournisseur = Mockery::mock();
        $fournisseur->shouldReceive('enablePKCE')->andReturnSelf();
        $fournisseur->shouldReceive('user')->andThrow(new \RuntimeException('connexion refusée'));
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($fournisseur);

        $this->get('/auth/keycloak/retour?code=abc&state=xyz')->assertStatus(503)->assertSee('Service de connexion indisponible');
    }

    public function test_la_deconnexion_ferme_la_session_keycloak_et_revient_au_portail(): void
    {
        $reponse = $this->withSession($this->sessionConnectee())->post('/deconnexion');

        $url = $reponse->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/realms/tahiry/protocol/openid-connect/logout', $url);
        $this->assertStringContainsString('id_token_hint=jeton-id-hery', $url);
        $this->assertStringContainsString('post_logout_redirect_uri='.urlencode(self::PORTAIL.'/'), $url);
        $this->assertNull(session('utilisateur'));
    }

    public function test_la_deconnexion_demandee_par_keycloak_ferme_la_session_de_l_outil(): void
    {
        $this->withSession($this->sessionConnectee())->get('/auth/deconnexion-sso?sid=session-123')->assertOk();

        $this->assertNull(session('utilisateur'));
    }

    public function test_une_deconnexion_sso_pour_une_autre_session_est_ignoree(): void
    {
        $this->withSession($this->sessionConnectee())->get('/auth/deconnexion-sso?sid=autre-session')->assertOk();

        $this->assertSame('Hery Rakoto', session('utilisateur.nom'));
    }
}
