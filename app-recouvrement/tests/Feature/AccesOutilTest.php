<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifierJetonCsrf;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Accès aux pages de l'outil : jeton valide + droits confirmés par le portail à chaque page. */
class AccesOutilTest extends TestCase
{
    public function test_un_utilisateur_autorise_par_le_portail_accede_a_l_outil(): void
    {
        $this->simulerPortail('actif');

        $this->withSession($this->sessionConnectee())
            ->get('/')
            ->assertOk()
            ->assertSee('<h1>Tableau de bord</h1>', false)
            ->assertSee('Dossiers de IMF Fanilo');

        // Le portail est interrogé avec le jeton d'accès de l'utilisateur
        Http::assertSent(fn (Request $r) => $r->url() === self::PORTAIL.'/api/me/apps' && $r->hasHeader('Authorization', 'Bearer jeton-acces-hery'));
    }

    public function test_la_page_contient_le_selecteur_d_applications_commun(): void
    {
        $this->simulerPortail('actif');

        $html = $this->withSession($this->sessionConnectee())->get('/')->getContent();

        $this->assertStringContainsString('<tahiry-selecteur', $html);
        $this->assertStringContainsString('outil="recouvrement"', $html);
        $this->assertStringContainsString('organisation="IMF Fanilo"', $html, 'le nom de l\'organisation vient du portail');
        $this->assertStringContainsString(self::PORTAIL.'/ui/tahiry-selecteur.js', $html);
        // Les données sont échappées dans l'attribut (pas d'injection HTML possible)
        $this->assertStringContainsString('donnees="[{&quot;code&quot;:&quot;recouvrement&quot;', $html);
    }

    public function test_outil_non_souscrit_par_l_organisation(): void
    {
        $this->simulerPortail('non_souscrit');

        $this->withSession($this->sessionConnectee())
            ->get('/')
            ->assertForbidden()
            ->assertSee('n&#039;est pas inclus dans l&#039;abonnement', false);
    }

    public function test_outil_souscrit_mais_non_attribue_a_l_utilisateur(): void
    {
        $this->simulerPortail('sans_acces');

        $this->withSession($this->sessionConnectee())
            ->get('/')
            ->assertForbidden()
            ->assertSee('ne vous a pas été attribué', false);
    }

    public function test_un_jeton_expire_relance_la_connexion_sans_perdre_la_page_demandee(): void
    {
        $this->simulerPortail('actif');

        $this->withSession($this->sessionConnectee(['keycloak' => ['expire_le' => time() - 1]]))
            ->get('/?page=2')
            ->assertRedirect('/connexion');

        $this->assertNull(session('utilisateur'));
        $this->assertSame(config('app.url').'/?page=2', session('url.intended'));
        Http::assertNothingSent(); // inutile d'appeler le portail avec un jeton expiré
    }

    public function test_un_jeton_refuse_par_le_portail_relance_la_connexion(): void
    {
        $this->simulerPortail(statut: 401);

        $this->withSession($this->sessionConnectee())->get('/')->assertRedirect('/connexion');

        $this->assertNull(session('utilisateur'));
    }

    public function test_portail_en_erreur(): void
    {
        $this->simulerPortail(statut: 500);

        $this->withSession($this->sessionConnectee())
            ->get('/')
            ->assertStatus(503)
            ->assertSee('Portail Tahiry injoignable');
    }

    public function test_portail_injoignable(): void
    {
        // Portail arrêté : pas de réponse du tout (et non une réponse en erreur)
        Http::fake(fn () => throw new ConnectionException('Connexion refusée'));

        $this->withSession($this->sessionConnectee())
            ->get('/')
            ->assertStatus(503)
            ->assertSee('Portail Tahiry injoignable');
    }

    public function test_aucun_cookie_xsrf_n_est_depose(): void
    {
        // En développement, portail et outils partagent « localhost » : le cookie XSRF-TOKEN de l'outil
        // écraserait celui du portail. L'outil n'utilise que des formulaires classiques (@csrf).
        $this->simulerPortail('actif');

        $reponse = $this->withSession($this->sessionConnectee())->get('/');

        $this->assertNull(collect($reponse->headers->getCookies())->first(fn ($c) => $c->getName() === 'XSRF-TOKEN'));
    }

    public function test_le_formulaire_de_deconnexion_porte_le_jeton_csrf(): void
    {
        // Laravel ne vérifie pas le jeton CSRF pendant les tests : on vérifie donc qu'il est bien présent dans le formulaire
        $this->simulerPortail('actif');

        $html = $this->withSession($this->sessionConnectee() + ['_token' => 'jeton-csrf-de-test'])->get('/')->getContent();

        $this->assertMatchesRegularExpression(
            '#<form method="POST" action="[^"]*/deconnexion">\s*<input type="hidden" name="_token" value="jeton-csrf-de-test"#',
            $html,
        );
    }

    public function test_la_verification_csrf_n_est_pas_desactivee_par_l_outil(): void
    {
        // Le remplacement du middleware ne fait que retirer le cookie XSRF-TOKEN : aucune route n'est exclue
        $middleware = app(VerifierJetonCsrf::class);
        $proprietes = (new \ReflectionClass($middleware));

        $this->assertSame([], $proprietes->getProperty('except')->getValue($middleware));
        $this->assertFalse($proprietes->getProperty('addHttpCookie')->getValue($middleware));
    }
}
