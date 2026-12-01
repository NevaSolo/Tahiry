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
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Back-office éditeur, lot 1 : accès, tableau de bord, organisations. */
class AdminOrganisationsTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';
    private const ID_PARENT = 'groupe-organisations-0001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function hery(): Utilisateur
    {
        return Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
    }

    private function simulerKeycloak(int $statutGroupe = 201): void
    {
        Http::fake([
            'localhost:8180/realms/tahiry/protocol/openid-connect/token' => Http::response(['access_token' => 'jeton-technique', 'expires_in' => 300]),
            'localhost:8180/admin/realms/tahiry/group-by-path/organisations' => Http::response(['id' => self::ID_PARENT]),
            'localhost:8180/admin/realms/tahiry/groups/*/children' => Http::response(null, $statutGroupe),
            'localhost:8180/admin/realms/tahiry/users/*/execute-actions-email*' => Http::response(null, 204),
            'localhost:8180/admin/realms/tahiry/users/*' => Http::response(null, 204),
            'localhost:8180/admin/realms/tahiry/users' => Http::response(null, 201, ['Location' => self::ADMIN.'/users/9b2f1c7e-0000-4000-8000-0000000000aa']),
        ]);
    }

    private function nouvelle(array $surcharge = []): array
    {
        return $surcharge + ['nom' => 'IMF Soa Mahery', 'code' => 'imf-soa-mahery', 'type' => 'imf', 'nif' => '4001234567', 'email' => 'contact@soamahery.mg'];
    }

    public function test_le_back_office_est_reserve_au_super_admin(): void
    {
        $this->actingAs($this->hery())->get('/admin')->assertForbidden();
        $this->actingAs($this->hery())->get('/admin/organisations')->assertForbidden();
        $this->actingAs($this->hery())->post('/admin/organisations', $this->nouvelle())->assertForbidden();

        $this->assertDatabaseMissing('organisations', ['code' => 'imf-soa-mahery']);
    }

    public function test_un_visiteur_est_renvoye_vers_la_connexion(): void
    {
        $this->get('/admin')->assertRedirect();
    }

    public function test_tableau_de_bord_affiche_les_indicateurs_hors_editeur(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/TableauDeBord')
                ->where('indicateurs.organisations.actives', Organisation::where('type', '!=', 'editeur')->where('statut', 'actif')->count())
                ->where('indicateurs.utilisateurs.actifs', Utilisateur::whereHas('organisation', fn ($q) => $q->where('type', '!=', 'editeur'))->where('statut', 'actif')->count())
                ->has('indicateurs.renouvellements')
                ->has('indicateurs.retards'));
    }

    public function test_liste_et_filtres(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin/organisations?recherche=fanilo')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Organisations/Index')
                ->has('organisations.data', 1)
                ->where('organisations.data.0.code', 'imf-fanilo'));

        $this->actingAs($this->superAdmin())->get('/admin/organisations?type=editeur')
            ->assertInertia(fn (AssertableInertia $p) => $p->has('organisations.data', 1)->where('organisations.data.0.type', 'editeur'));
    }

    public function test_creer_une_organisation_cree_aussi_son_groupe_keycloak(): void
    {
        $this->simulerKeycloak();

        $reponse = $this->actingAs($this->superAdmin())->post('/admin/organisations', $this->nouvelle());

        $organisation = Organisation::where('code', 'imf-soa-mahery')->firstOrFail();
        $reponse->assertRedirect("/admin/organisations/{$organisation->id}")->assertSessionHas('succes');
        $this->assertSame('actif', $organisation->statut);
        $this->assertSame('imf', $organisation->type);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::ADMIN.'/groups/'.self::ID_PARENT.'/children'
            && $r['name'] === 'imf-soa-mahery');
        $this->assertTrue(JournalAudit::where('action', 'organisation_creee')->where('organisation_id', $organisation->id)->exists());
    }

    public function test_groupe_deja_present_dans_keycloak_est_tolere(): void
    {
        $this->simulerKeycloak(statutGroupe: 409);

        $this->actingAs($this->superAdmin())->post('/admin/organisations', $this->nouvelle())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('organisations', ['code' => 'imf-soa-mahery']);
    }

    public function test_keycloak_indisponible_aucune_organisation_creee(): void
    {
        $this->simulerKeycloak(statutGroupe: 500);

        $this->actingAs($this->superAdmin())->from('/admin/organisations')
            ->post('/admin/organisations', $this->nouvelle())
            ->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('organisations', ['code' => 'imf-soa-mahery']);
    }

    public function test_code_invalide_ou_deja_pris(): void
    {
        $this->simulerKeycloak();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/organisations', $this->nouvelle(['code' => 'IMF Soa']))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/organisations', $this->nouvelle(['code' => 'imf-fanilo']))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/organisations', $this->nouvelle(['type' => 'editeur']))->assertSessionHasErrors('type');

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/children'));
    }

    public function test_fiche_et_modification(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();

        $this->actingAs($this->superAdmin())->get("/admin/organisations/{$fanilo->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Organisations/Show')
                ->where('organisation.code', 'imf-fanilo')
                ->has('utilisateurs')
                ->has('outilsSouscrits')
                ->has('historique'));

        $this->actingAs($this->superAdmin())->patch("/admin/organisations/{$fanilo->id}", [
            'nom' => 'IMF Fanilo SA', 'type' => 'imf', 'telephone' => '+261 34 11 222 33', 'code' => 'pirate',
        ])->assertSessionHasNoErrors();

        $fanilo->refresh();
        $this->assertSame('IMF Fanilo SA', $fanilo->nom);
        $this->assertSame('imf-fanilo', $fanilo->code, 'Le code ne change jamais');
        $this->assertTrue(JournalAudit::where('action', 'organisation_modifiee')->exists());
    }

    public function test_suspendre_coupe_l_acces_puis_reactiver_le_rend(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/suspendre")->assertSessionHas('succes');
        $this->assertSame('suspendu', $fanilo->refresh()->statut);
        $this->assertTrue(JournalAudit::where('action', 'organisation_suspendue')->exists());

        // Un utilisateur de l'organisation suspendue est déconnecté à sa prochaine requête
        $this->actingAs($this->hery())->get('/utilisateurs')->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/reactiver")->assertSessionHas('succes');
        $this->assertSame('actif', $fanilo->refresh()->statut);
        $this->actingAs($this->hery())->get('/utilisateurs')->assertOk();
    }

    public function test_l_organisation_editeur_ne_peut_pas_etre_suspendue(): void
    {
        $editeur = Organisation::where('type', 'editeur')->firstOrFail();

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$editeur->id}/suspendre")->assertSessionHasErrors('statut');
        $this->assertSame('actif', $editeur->refresh()->statut);
    }

    public function test_inviter_l_administrateur_d_une_organisation_cliente(): void
    {
        $this->simulerKeycloak();
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();

        $this->actingAs($this->superAdmin())->from("/admin/organisations/{$fanilo->id}")
            ->post("/admin/organisations/{$fanilo->id}/invitations", [
                'prenom' => 'Lova', 'nom' => 'Randria', 'email' => 'lova@exemple.mg', 'telephone' => null, 'agence_id' => null,
                'role_portail' => 'admin_organisation', 'acces' => ['recouvrement' => 'administrateur'],
            ])
            ->assertRedirect("/admin/organisations/{$fanilo->id}")
            ->assertSessionHasNoErrors();

        $lova = Utilisateur::where('email', 'lova@exemple.mg')->firstOrFail();
        $this->assertSame($fanilo->id, $lova->organisation_id, 'Rattaché à l’organisation visée, pas à celle du super-admin');
        $this->assertSame('admin_organisation', $lova->role_portail);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::ADMIN.'/users'
            && $r['groups'] === ['/organisations/imf-fanilo']);
    }

    public function test_un_admin_d_organisation_ne_peut_pas_inviter_ailleurs(): void
    {
        $this->simulerKeycloak();
        $autre = Organisation::where('type', 'editeur')->firstOrFail();

        $this->actingAs($this->hery())->post("/admin/organisations/{$autre->id}/invitations", [
            'prenom' => 'X', 'nom' => 'Y', 'email' => 'x@exemple.mg', 'role_portail' => 'utilisateur', 'acces' => [],
        ])->assertForbidden();

        Http::assertNothingSent();
    }
}
