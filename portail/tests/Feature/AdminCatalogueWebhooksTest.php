<?php

namespace Tests\Feature;

use App\Jobs\LivrerWebhook;
use App\Models\EnvoiWebhook;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\IndicateursPlateforme;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Back-office éditeur, lot 4 : catalogue (outils, offres) et suivi des webhooks. */
class AdminCatalogueWebhooksTest extends TestCase
{
    use RefreshDatabase;

    /** Groupes Keycloak simulés : chemin => identifiant. */
    private array $groupes = ['/outils' => 'g-outils', '/organisations' => 'g-organisations'];

    private bool $keycloakEnPanne = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();

        Http::fake(function (Request $r) {
            $url = $r->url();

            if (str_contains($url, '/protocol/openid-connect/token')) {
                return Http::response(['access_token' => 'jeton', 'expires_in' => 300]);
            }
            if ($this->keycloakEnPanne && str_contains($url, '/admin/realms/')) {
                return Http::response(null, 503);
            }
            if (preg_match('#/group-by-path(/.+)$#', $url, $m)) {
                $chemin = urldecode($m[1]);

                return isset($this->groupes[$chemin]) ? Http::response(['id' => $this->groupes[$chemin]]) : Http::response(null, 404);
            }
            if ($r->method() === 'POST' && preg_match('#/groups/([^/]+)/children$#', $url, $m)) {
                $parent = array_search($m[1], $this->groupes, true);
                $this->groupes["{$parent}/{$r['name']}"] = 'g-'.Str::random(6);

                return Http::response(null, 201);
            }
            if (str_starts_with($url, 'http://localhost:8101/')) {
                return Http::response(['statut' => 'traite']);
            }

            return Http::response(null, 500);
        });
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function recouvrement(): Outil
    {
        return Outil::where('code', 'recouvrement')->firstOrFail();
    }

    private function donneesOutil(array $surcharge = []): array
    {
        return $surcharge + [
            'code' => 'gestion-stock', 'sigle' => 'GS', 'nom' => 'Gestion de stock', 'description' => 'Stocks et inventaires des agences',
            'presentation' => null, 'prix_indicatif' => 300000, 'url' => 'http://localhost:8110', 'couleur' => '#0EA5E9',
            'roles' => ['administrateur', 'magasinier'], 'client_oidc_id' => 'app-stock', 'url_sante' => null, 'url_webhook' => null,
            'ordre' => 80, 'statut' => 'bientot',
        ];
    }

    private function champsOutil(Outil $o, array $surcharge = []): array
    {
        return $surcharge + [
            'sigle' => $o->sigle, 'nom' => $o->nom, 'description' => $o->description, 'presentation' => $o->presentation,
            'prix_indicatif' => $o->prix_indicatif, 'url' => $o->url, 'couleur' => $o->couleur, 'roles' => $o->roles_json,
            'client_oidc_id' => $o->client_oidc_id, 'url_sante' => $o->url_sante, 'url_webhook' => $o->url_webhook, 'ordre' => $o->ordre, 'statut' => $o->statut,
        ];
    }

    // --- Accès et affichage ---

    public function test_reserve_au_super_admin(): void
    {
        $hery = Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();

        $this->actingAs($hery)->get('/admin/catalogue')->assertForbidden();
        $this->actingAs($hery)->get('/admin/webhooks')->assertForbidden();
        $this->actingAs($hery)->post("/admin/catalogue/outils/{$this->recouvrement()->id}/secret")->assertForbidden();
    }

    public function test_le_secret_n_est_jamais_affiche_dans_le_catalogue(): void
    {
        $secret = $this->recouvrement()->secret_webhook;
        $this->assertNotEmpty($secret);

        $reponse = $this->actingAs($this->superAdmin())->get('/admin/catalogue')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Catalogue/Index')
                ->where('outils.0.code', Outil::orderBy('ordre')->orderBy('nom')->value('code'))
                ->where('secretGenere', null));
        $this->assertStringNotContainsString($secret, $reponse->getContent());
    }

    // --- Outils ---

    public function test_ajouter_un_outil_cree_ses_groupes_de_roles(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/catalogue/outils', $this->donneesOutil())->assertSessionHasNoErrors()->assertSessionHas('succes');

        $outil = Outil::where('code', 'gestion-stock')->firstOrFail();
        $this->assertSame(['administrateur', 'magasinier'], $outil->roles_json);
        $this->assertSame('#0ea5e9', $outil->couleur);
        $this->assertArrayHasKey('/outils/gestion-stock/administrateur', $this->groupes);
        $this->assertArrayHasKey('/outils/gestion-stock/magasinier', $this->groupes);
        $this->assertTrue(JournalAudit::where('action', 'outil_cree')->exists());
    }

    public function test_keycloak_indisponible_aucun_outil_cree(): void
    {
        $this->keycloakEnPanne = true;

        $this->actingAs($this->superAdmin())->post('/admin/catalogue/outils', $this->donneesOutil())->assertSessionHasErrors('roles');
        $this->assertFalse(Outil::where('code', 'gestion-stock')->exists());
    }

    public function test_validation_d_un_outil(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/catalogue/outils', $this->donneesOutil(['code' => 'recouvrement']))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/catalogue/outils', $this->donneesOutil(['couleur' => 'bleu', 'sigle' => 'trop-long', 'roles' => []]))
            ->assertSessionHasErrors(['couleur', 'sigle', 'roles']);
        $this->actingAs($admin)->post('/admin/catalogue/outils', $this->donneesOutil(['roles' => ['agent', 'Agent Spécial']]))->assertSessionHasErrors('roles.1');
    }

    public function test_un_role_encore_attribue_ne_peut_pas_etre_retire(): void
    {
        $outil = $this->recouvrement();
        $roleUtilise = \DB::table('acces_outils')->where('outil_id', $outil->id)->value('role');
        $this->assertNotNull($roleUtilise);

        $this->actingAs($this->superAdmin())->patch("/admin/catalogue/outils/{$outil->id}", $this->champsOutil($outil, [
            'roles' => array_values(array_diff($outil->roles_json, [$roleUtilise])),
        ]))->assertSessionHasErrors('roles');

        $this->assertContains($roleUtilise, $outil->refresh()->roles_json);
    }

    public function test_modifier_un_outil_et_ajouter_un_role(): void
    {
        $outil = $this->recouvrement();

        $this->actingAs($this->superAdmin())->patch("/admin/catalogue/outils/{$outil->id}", $this->champsOutil($outil, [
            'nom' => 'Recouvrement Pro', 'roles' => [...$outil->roles_json, 'juriste'], 'code' => 'pirate',
        ]))->assertSessionHasNoErrors();

        $outil->refresh();
        $this->assertSame('Recouvrement Pro', $outil->nom);
        $this->assertSame('recouvrement', $outil->code);
        $this->assertContains('juriste', $outil->roles_json);
        $this->assertArrayHasKey('/outils/recouvrement/juriste', $this->groupes);

        $trace = JournalAudit::where('action', 'outil_modifie')->latest('id')->firstOrFail();
        $this->assertSame(['nom', 'roles_json'], array_keys($trace->apres_json));
    }

    public function test_nouveau_secret_affiche_une_seule_fois(): void
    {
        $outil = $this->recouvrement();
        $ancien = $outil->secret_webhook;

        $this->actingAs($this->superAdmin())->post("/admin/catalogue/outils/{$outil->id}/secret")->assertSessionHas('secretWebhook');
        $nouveau = $outil->refresh()->secret_webhook;
        $this->assertNotSame($ancien, $nouveau);
        $this->assertSame(48, strlen($nouveau));

        $this->actingAs($this->superAdmin())->get('/admin/catalogue')->assertInertia(fn (AssertableInertia $p) => $p->where('secretGenere.valeur', $nouveau));
        $this->actingAs($this->superAdmin())->get('/admin/catalogue')->assertInertia(fn (AssertableInertia $p) => $p->where('secretGenere', null));
        $this->assertTrue(JournalAudit::where('action', 'secret_webhook_renouvele')->exists());
    }

    public function test_tester_le_webhook_d_un_outil(): void
    {
        $outil = $this->recouvrement();

        $this->actingAs($this->superAdmin())->post("/admin/catalogue/outils/{$outil->id}/test")->assertSessionHas('succes', fn ($m) => str_contains($m, 'HTTP 200'));

        $ping = EnvoiWebhook::where('evenement', 'ping')->firstOrFail();
        $this->assertSame('livre', $ping->statut);
        Http::assertSent(fn (Request $r) => $r->url() === $outil->url_webhook
            && $r->hasHeader('X-Tahiry-Signature')
            && $r->header('X-Tahiry-Evenement')[0] === 'ping');
    }

    public function test_un_test_en_echec_ne_compte_pas_dans_le_tableau_de_bord(): void
    {
        $outil = $this->recouvrement();
        $outil->update(['url_webhook' => 'http://localhost:8199/injoignable']);

        $this->actingAs($this->superAdmin())->post("/admin/catalogue/outils/{$outil->id}/test")->assertSessionHas('erreur', fn ($m) => str_contains($m, 'HTTP 500'));
        $this->assertSame('abandonne', EnvoiWebhook::where('evenement', 'ping')->value('statut'));
        $this->assertSame(0, app(IndicateursPlateforme::class)->calculer()['webhooksEnEchec']);
    }

    // --- Offres ---

    public function test_creer_et_modifier_une_offre(): void
    {
        $admin = $this->superAdmin();
        $ids = Outil::whereIn('code', ['recouvrement', 'kyc'])->pluck('id')->all();

        $this->actingAs($admin)->post('/admin/catalogue/offres', [
            'code' => 'pack-conformite', 'nom' => 'Pack Conformité', 'prix_mensuel' => 900000, 'cycle_facturation' => 'mensuel',
            'max_utilisateurs' => 15, 'est_active' => true, 'outils' => $ids,
        ])->assertSessionHasNoErrors();

        $offre = Offre::where('code', 'pack-conformite')->firstOrFail();
        $this->assertEqualsCanonicalizing($ids, $offre->outils()->pluck('outils.id')->all());

        $this->actingAs($admin)->patch("/admin/catalogue/offres/{$offre->id}", [
            'nom' => 'Pack Conformité+', 'prix_mensuel' => 950000, 'cycle_facturation' => 'annuel', 'max_utilisateurs' => null,
            'est_active' => false, 'outils' => [$ids[0]], 'code' => 'pirate',
        ])->assertSessionHas('succes', fn ($m) => str_contains($m, 'Nouveau prix'));

        $offre->refresh();
        $this->assertSame('pack-conformite', $offre->code);
        $this->assertSame(950000, $offre->prix_mensuel);
        $this->assertFalse($offre->est_active);
        $this->assertNull($offre->max_utilisateurs);
        $this->assertSame([$ids[0]], $offre->outils()->pluck('outils.id')->all());

        $this->actingAs($admin)->post('/admin/catalogue/offres', ['code' => 'pack-conformite', 'nom' => 'X', 'prix_mensuel' => 1, 'cycle_facturation' => 'mensuel', 'outils' => []])
            ->assertSessionHasErrors(['code', 'outils']);
    }

    // --- Webhooks ---

    private function envoiAbandonne(array $surcharge = []): EnvoiWebhook
    {
        return EnvoiWebhook::create($surcharge + [
            'identifiant' => (string) Str::uuid(), 'outil_id' => $this->recouvrement()->id, 'evenement' => 'user.disabled',
            'donnees_json' => ['utilisateur' => ['email' => 'rado@exemple.mg']], 'statut' => 'abandonne', 'tentatives' => 6,
            'dernier_code_http' => 503, 'derniere_erreur' => 'Service indisponible',
        ]);
    }

    public function test_liste_des_webhooks_abandonnes(): void
    {
        $this->envoiAbandonne();
        EnvoiWebhook::create(['identifiant' => (string) Str::uuid(), 'outil_id' => $this->recouvrement()->id, 'evenement' => 'user.enabled', 'donnees_json' => [], 'statut' => 'livre', 'livre_le' => now()]);

        $this->actingAs($this->superAdmin())->get('/admin/webhooks')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Webhooks/Index')
                ->where('filtres.statut', 'abandonne')
                ->has('envois.data', 1)
                ->where('envois.data.0.concerne', 'rado@exemple.mg')
                ->where('totaux.abandonnes', 1)
                ->where('totaux.livres24h', 1));
    }

    public function test_relancer_un_envoi_abandonne(): void
    {
        $envoi = $this->envoiAbandonne();
        $livre = $this->envoiAbandonne(['statut' => 'livre']);

        $this->actingAs($this->superAdmin())->post("/admin/webhooks/{$envoi->id}/relancer")->assertSessionHas('succes');
        $this->assertSame('en_attente', $envoi->refresh()->statut);
        Queue::assertPushed(LivrerWebhook::class, fn ($job) => $job->envoiId === $envoi->id);

        $this->actingAs($this->superAdmin())->post("/admin/webhooks/{$livre->id}/relancer")->assertSessionHas('erreur');
    }

    public function test_relancer_tous_les_envois_d_un_outil(): void
    {
        $a = $this->envoiAbandonne();
        $b = $this->envoiAbandonne();
        $ping = $this->envoiAbandonne(['evenement' => 'ping']);
        $autre = $this->envoiAbandonne(['outil_id' => Outil::where('code', 'kyc')->value('id')]);

        $this->actingAs($this->superAdmin())->post('/admin/webhooks/relancer', ['outil' => $this->recouvrement()->id])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, '2 envoi(s)'));

        $this->assertSame('en_attente', $a->refresh()->statut);
        $this->assertSame('en_attente', $b->refresh()->statut);
        $this->assertSame('abandonne', $ping->refresh()->statut, 'Les tests ne sont pas relancés');
        $this->assertSame('abandonne', $autre->refresh()->statut);
    }
}
