<?php

namespace Tests\Feature;

use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\Utilisateur;
use App\Services\SynchronisationKeycloak;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SynchronisationKeycloakTest extends TestCase
{
    use RefreshDatabase;

    private const SUB = 'aaaaaaaa-0000-4000-8000-000000000001';
    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';

    /** Groupes existants dans Keycloak : chemin => identifiant. */
    private const GROUPES = [
        '/organisations/imf-fanilo' => 'g-org',
        '/roles-portail/admin_organisation' => 'g-admin',
        '/roles-portail/facturation' => 'g-fact',
        '/roles-portail/utilisateur' => 'g-util',
        '/outils/recouvrement/agent' => 'g-rc-agent',
        '/outils/recouvrement/superviseur' => 'g-rc-sup',
        '/groupe-externe' => 'g-externe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Utilisateur::where('email', 'rado@exemple.mg')->update(['identifiant_keycloak' => self::SUB]);
    }

    private function rado(): Utilisateur
    {
        return Utilisateur::where('email', 'rado@exemple.mg')->firstOrFail();
    }

    /**
     * Simule Keycloak : le compte est actuellement membre des groupes $actuels.
     *
     * @param  string[]  $actuels
     */
    private function simulerKeycloak(array $actuels, bool $actif = true, string $prenom = 'Rado', array $comptesParEmail = []): void
    {
        $groupesActuels = array_map(fn ($c) => ['id' => self::GROUPES[$c], 'path' => $c], $actuels);

        Http::fake(function (Request $r) use ($groupesActuels, $actif, $prenom, $comptesParEmail) {
            $url = $r->url();

            return match (true) {
                str_ends_with($url, '/openid-connect/token') => Http::response(['access_token' => 'jeton', 'expires_in' => 300]),
                $r->method() === 'GET' && str_contains($url, '/users?') => Http::response($comptesParEmail),
                str_contains($url, '/group-by-path') => ($id = self::GROUPES[urldecode(explode('/group-by-path', $url)[1])] ?? null)
                    ? Http::response(['id' => $id])
                    : Http::response(['error' => 'Group path does not exist'], 404),
                $r->method() === 'GET' && str_contains($url, '/users/'.self::SUB.'/groups') => Http::response($groupesActuels),
                $r->method() === 'GET' && str_ends_with($url, '/users/'.self::SUB) => Http::response([
                    'id' => self::SUB, 'username' => 'rado', 'email' => 'rado@exemple.mg', 'enabled' => $actif,
                    'firstName' => $prenom, 'lastName' => 'Andriana', 'attributes' => ['locale' => ['fr']],
                ]),
                default => Http::response(null, 204),
            };
        });
    }

    /** Libère le verrou d'unicité, comme le fait la file au démarrage de la tâche. */
    private function libererVerrou(int $utilisateurId): void
    {
        (new UniqueLock(app(Cache::class)))->release(new SynchroniserUtilisateurKeycloak($utilisateurId));
    }

    private function appels(string $methode, string $fin): int
    {
        return Http::recorded(fn (Request $r) => $r->method() === $methode && str_ends_with($r->url(), $fin))->count();
    }

    public function test_les_groupes_voulus_traduisent_l_etat_du_portail(): void
    {
        $this->assertSame(
            ['/organisations/imf-fanilo', '/roles-portail/utilisateur', '/outils/recouvrement/agent'],
            app(SynchronisationKeycloak::class)->groupesVoulus($this->rado()),
        );
    }

    public function test_ajoute_les_groupes_manquants_et_retire_les_anciens_sans_toucher_aux_autres(): void
    {
        // Keycloak : ancien rôle superviseur, rôle portail facturation, et un groupe hors gestion du portail
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/facturation', '/outils/recouvrement/superviseur', '/groupe-externe']);

        $rapport = app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        $this->assertEqualsCanonicalizing(['/roles-portail/utilisateur', '/outils/recouvrement/agent'], $rapport['ajoutes']);
        $this->assertEqualsCanonicalizing(['/roles-portail/facturation', '/outils/recouvrement/superviseur'], $rapport['retires']);
        $this->assertSame(1, $this->appels('PUT', '/users/'.self::SUB.'/groups/g-util'));
        $this->assertSame(1, $this->appels('PUT', '/users/'.self::SUB.'/groups/g-rc-agent'));
        $this->assertSame(1, $this->appels('DELETE', '/users/'.self::SUB.'/groups/g-fact'));
        $this->assertSame(1, $this->appels('DELETE', '/users/'.self::SUB.'/groups/g-rc-sup'));
        $this->assertSame(0, $this->appels('DELETE', '/groups/g-externe'), 'un groupe non géré par le portail n\'est jamais retiré');
        $this->assertSame(0, $this->appels('POST', '/logout'));
    }

    public function test_deja_a_jour_aucune_modification(): void
    {
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/utilisateur', '/outils/recouvrement/agent']);

        $rapport = app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        $this->assertSame([], $rapport['ajoutes']);
        $this->assertSame([], $rapport['retires']);
        Http::assertNotSent(fn (Request $r) => in_array($r->method(), ['PUT', 'DELETE', 'POST'], true) && ! str_ends_with($r->url(), '/token'));
    }

    public function test_un_outil_sans_groupe_keycloak_est_signale_sans_bloquer(): void
    {
        $rado = $this->rado();
        $rado->outils()->attach(\App\Models\Outil::where('code', 'credit')->value('id'), ['role' => 'analyste']);
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/utilisateur']);

        $rapport = app(SynchronisationKeycloak::class)->synchroniser($rado->fresh());

        $this->assertSame(['/outils/credit/analyste'], $rapport['ignores']);
        $this->assertSame(['/outils/recouvrement/agent'], $rapport['ajoutes']);
    }

    public function test_un_compte_desactive_est_desactive_dans_keycloak_et_ses_sessions_fermees(): void
    {
        $this->rado()->update(['statut' => 'desactive']);
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/utilisateur', '/outils/recouvrement/agent']);

        $rapport = app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        $this->assertFalse($rapport['actif']);
        $this->assertTrue($rapport['sessions_fermees']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::ADMIN.'/users/'.self::SUB
            && $r['enabled'] === false
            && $r['attributes'] === ['locale' => ['fr']]); // la représentation complète est renvoyée (rien n'est perdu)
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::ADMIN.'/users/'.self::SUB.'/logout');
    }

    public function test_la_reactivation_et_le_nom_sont_recopies(): void
    {
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/utilisateur', '/outils/recouvrement/agent'], actif: false, prenom: 'Ancien');

        app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::ADMIN.'/users/'.self::SUB
            && $r['enabled'] === true && $r['firstName'] === 'Rado');
    }

    public function test_la_langue_du_portail_est_recopiee_dans_keycloak(): void
    {
        // Compte Keycloak en français (simulé), Rado a choisi le malagasy dans le portail (F-80)
        $this->simulerKeycloak(['/organisations/imf-fanilo', '/roles-portail/utilisateur', '/outils/recouvrement/agent']);
        $this->rado()->updateQuietly(['langue' => 'mg']);

        app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::ADMIN.'/users/'.self::SUB
            && $r['attributes']['locale'] === ['mg'] && $r['firstName'] === 'Rado');
    }

    public function test_sans_compte_keycloak_rien_n_est_fait(): void
    {
        $this->simulerKeycloak([], comptesParEmail: []);
        $nirina = Utilisateur::where('email', 'nirina@exemple.mg')->first();

        $this->assertNull(app(SynchronisationKeycloak::class)->synchroniser($nirina));
        $this->assertNull($nirina->fresh()->identifiant_keycloak);
        Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET' && ! str_ends_with($r->url(), '/token'));
    }

    public function test_un_compte_keycloak_existant_est_retrouve_par_son_e_mail(): void
    {
        // Rado n'a pas encore d'identifiant dans le portail, mais son compte existe dans Keycloak
        Utilisateur::where('email', 'rado@exemple.mg')->update(['identifiant_keycloak' => null]);
        $this->simulerKeycloak(['/organisations/imf-fanilo'], comptesParEmail: [['id' => self::SUB, 'email' => 'rado@exemple.mg']]);

        $rapport = app(SynchronisationKeycloak::class)->synchroniser($this->rado());

        $this->assertSame(self::SUB, $this->rado()->identifiant_keycloak);
        $this->assertContains('/outils/recouvrement/agent', $rapport['ajoutes']);
    }

    public function test_les_actions_du_portail_declenchent_la_synchronisation(): void
    {
        Queue::fake();
        $hery = Utilisateur::where('email', 'hery@exemple.mg')->first();
        $rado = $this->rado();

        $this->actingAs($hery)->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'superviseur']]);
        $this->libererVerrou($rado->id); // simule le démarrage de la tâche précédente
        $this->actingAs($hery)->post("/utilisateurs/{$rado->id}/desactiver");
        $this->libererVerrou($rado->id);
        $this->actingAs($hery)->post("/utilisateurs/{$rado->id}/reactiver");

        Queue::assertPushed(SynchroniserUtilisateurKeycloak::class, 3);
    }

    public function test_des_modifications_en_attente_sont_regroupees(): void
    {
        Queue::fake();
        $hery = Utilisateur::where('email', 'hery@exemple.mg')->first();
        $rado = $this->rado();

        // Tant que la première tâche n'a pas démarré, les suivantes sont inutiles : elle lira l'état final
        $this->actingAs($hery)->post("/utilisateurs/{$rado->id}/desactiver");
        $this->actingAs($hery)->post("/utilisateurs/{$rado->id}/reactiver");

        Queue::assertPushed(SynchroniserUtilisateurKeycloak::class, 1);
    }

    public function test_une_modification_sans_changement_ne_declenche_rien(): void
    {
        Queue::fake();
        $rado = $this->rado();

        $this->actingAs(Utilisateur::where('email', 'hery@exemple.mg')->first())
            ->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'agent']]);

        Queue::assertNothingPushed();
    }

    public function test_la_commande_resynchronise_un_utilisateur(): void
    {
        $this->simulerKeycloak(['/organisations/imf-fanilo']);

        $this->artisan('tahiry:synchroniser-keycloak', ['email' => 'rado@exemple.mg'])
            ->expectsOutputToContain('rado@exemple.mg : actif · ajouté à /roles-portail/utilisateur, /outils/recouvrement/agent')
            ->assertSuccessful();
    }
}
