<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Double authentification côté portail (F-03) ; la règle elle-même est appliquée par Keycloak. */
class DoubleAuthentificationTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Utilisateur::where('email', 'hery@exemple.mg')->update(['identifiant_keycloak' => 'sub-hery']);
        Utilisateur::where('email', 'rado@exemple.mg')->update(['identifiant_keycloak' => 'sub-rado']);
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    /** Keycloak : chaque compte a un mot de passe ; ceux de $avecOtp ont aussi une application d'authentification. */
    private function simulerKeycloak(array $avecOtp = ['sub-hery', 'sub-rado']): void
    {
        Http::fake(function (Request $r) use ($avecOtp) {
            if (str_ends_with($r->url(), '/openid-connect/token')) {
                return Http::response(['access_token' => 'jeton', 'expires_in' => 300]);
            }
            if ($r->method() === 'GET' && preg_match('#/users/([^/]+)/credentials$#', $r->url(), $m)) {
                $identifiants = [['id' => "mdp-{$m[1]}", 'type' => 'password']];
                if (in_array($m[1], $avecOtp, true)) {
                    $identifiants[] = ['id' => "otp-{$m[1]}", 'type' => 'otp', 'userLabel' => 'Téléphone', 'createdDate' => 1764576000000];
                }

                return Http::response($identifiants);
            }

            return Http::response(null, 204);
        });
    }

    private function suppressions(): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'DELETE')->map(fn ($p) => basename($p[0]->url()))->values()->all();
    }

    public function test_la_page_securite_affiche_l_etat(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->u('hery@exemple.mg'))->get('/compte/securite')->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Compte/Securite')
                ->where('deuxFacteurs.active', true)
                ->where('deuxFacteurs.obligatoire', true)
                ->where('deuxFacteurs.appareils.0.nom', 'Téléphone'));

        $this->actingAs($this->u('rado@exemple.mg'))->get('/compte/securite')
            ->assertInertia(fn (Page $page) => $page->where('deuxFacteurs.obligatoire', false));
    }

    public function test_keycloak_injoignable_la_page_reste_accessible(): void
    {
        Http::fake(fn () => Http::response('panne', 500));

        $this->actingAs($this->u('rado@exemple.mg'))->get('/compte/securite')->assertOk()
            ->assertInertia(fn (Page $page) => $page->where('deuxFacteurs', null));
    }

    public function test_activer_et_changer_de_mot_de_passe_passent_par_keycloak(): void
    {
        $url = $this->actingAs($this->u('rado@exemple.mg'))->get('/compte/securite/activer')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('kc_action=CONFIGURE_TOTP', $url);
        $this->assertStringContainsString('code_challenge_method=S256', $url);
        $this->assertSame(route('compte.securite'), session('url.intended'));

        $url = $this->actingAs($this->u('rado@exemple.mg'))->get('/compte/securite/mot-de-passe')->headers->get('Location');
        $this->assertStringContainsString('kc_action=UPDATE_PASSWORD', $url);
    }

    public function test_un_utilisateur_peut_retirer_une_double_authentification_facultative(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->u('rado@exemple.mg'))->from('/compte/securite')
            ->delete('/compte/securite/double-authentification')
            ->assertRedirect('/compte/securite')
            ->assertSessionHas('succes');

        $this->assertSame(['otp-sub-rado'], $this->suppressions(), 'seul l’appareil est supprimé, jamais le mot de passe');
        $this->assertTrue(JournalAudit::where('action', 'double_authentification_retiree')->exists());
    }

    public function test_un_administrateur_ne_peut_pas_retirer_sa_double_authentification_obligatoire(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->u('hery@exemple.mg'))->from('/compte/securite')
            ->delete('/compte/securite/double-authentification')
            ->assertSessionHas('erreur');

        $this->assertSame([], $this->suppressions());
    }

    public function test_remplacer_son_appareil(): void
    {
        $this->simulerKeycloak();

        $reponse = $this->actingAs($this->u('hery@exemple.mg'))->post('/compte/securite/remplacer');

        $this->assertSame(['otp-sub-hery'], $this->suppressions());
        $cible = $reponse->headers->get('Location') ?? $reponse->headers->get('X-Inertia-Location');
        $this->assertStringContainsString('kc_action=CONFIGURE_TOTP', $cible);
        $this->assertTrue(JournalAudit::where('action', 'double_authentification_retiree')->first()->apres_json['remplacement']);
    }

    public function test_l_administrateur_voit_l_etat_et_reinitialise_la_double_authentification_d_un_collegue(): void
    {
        $this->simulerKeycloak();
        $hery = $this->u('hery@exemple.mg');
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($hery)->getJson("/utilisateurs/{$rado->id}/double-authentification")
            ->assertOk()->assertJson(['disponible' => true, 'active' => true, 'obligatoire' => false]);

        $this->actingAs($hery)->from('/utilisateurs')
            ->delete("/utilisateurs/{$rado->id}/double-authentification")
            ->assertSessionHas('succes', 'Double authentification de Rado Andriana réinitialisée.');

        $this->assertSame(['otp-sub-rado'], $this->suppressions());
        $this->assertSame($rado->id, JournalAudit::where('action', 'double_authentification_reinitialisee')->first()->entite_id);
    }

    public function test_reinitialiser_un_administrateur_annonce_la_reconfiguration(): void
    {
        $fara = $this->u('fara@exemple.mg');
        $fara->update(['role_portail' => 'admin_organisation', 'identifiant_keycloak' => 'sub-fara']);
        $this->simulerKeycloak(['sub-fara']);

        $this->actingAs($this->u('hery@exemple.mg'))->delete("/utilisateurs/{$fara->id}/double-authentification")
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'nouvelle configuration lui sera demandée à sa prochaine connexion'));
    }

    public function test_un_compte_jamais_connecte(): void
    {
        $this->simulerKeycloak();
        $nirina = $this->u('nirina@exemple.mg'); // pas d'identifiant Keycloak dans ce jeu de test

        $this->actingAs($this->u('hery@exemple.mg'))->getJson("/utilisateurs/{$nirina->id}/double-authentification")
            ->assertJson(['disponible' => false, 'active' => false]);
        Http::assertNothingSent();
    }

    public function test_acces_refuse_hors_administration_et_hors_organisation(): void
    {
        $this->simulerKeycloak();
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($rado)->getJson('/utilisateurs/'.$this->u('hery@exemple.mg')->id.'/double-authentification')->assertForbidden();
        $this->actingAs($rado)->delete('/utilisateurs/'.$this->u('hery@exemple.mg')->id.'/double-authentification')->assertForbidden();

        $autre = Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'pme']);
        $etranger = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Jean', 'nom' => 'Autre', 'email' => 'jean@autre.mg', 'role_portail' => 'admin_organisation']);
        $this->actingAs($etranger)->delete("/utilisateurs/{$rado->id}/double-authentification")->assertForbidden();

        $this->assertSame([], $this->suppressions());
    }
}
