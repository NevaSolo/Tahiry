<?php

namespace Tests\Feature;

use App\Models\Annonce;
use App\Models\JournalAudit;
use App\Models\NotificationUtilisateur;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Annonces du lanceur (F-15). */
class AnnoncesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function fanilo(): Organisation
    {
        return Organisation::where('code', 'imf-fanilo')->firstOrFail();
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + [
            'titre' => 'Nouveau : export CSV des impayés', 'texte' => 'Exportez vos impayés en un clic depuis Recouvrement.',
            'niveau' => 'nouveaute', 'lien' => '/support', 'libelle_lien' => 'Une question ?',
            'debut_le' => now()->subMinute()->format('Y-m-d\TH:i'), 'fin_le' => null,
            'organisation_ids' => [], 'roles' => [], 'dans_la_cloche' => true,
        ];
    }

    /** Annonces affichées sur le lanceur de cet utilisateur. */
    private function lanceur(Utilisateur $u): array
    {
        return $this->actingAs($u)->get('/')->viewData('page')['props']['annonces'];
    }

    public function test_reserve_a_l_equipe_tahiry(): void
    {
        $this->actingAs($this->u('hery'))->get('/admin/annonces')->assertForbidden();
        $this->actingAs($this->u('hery'))->post('/admin/annonces', $this->donnees())->assertForbidden();
    }

    public function test_publier_affiche_sur_le_lanceur_et_dans_la_cloche(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees())
            ->assertSessionHasNoErrors()->assertSessionHas('succes', fn ($m) => str_contains($m, 'envoyée dans la cloche'));

        $annonce = Annonce::firstOrFail();
        $this->assertNotNull($annonce->diffusee_le);
        $this->assertSame('Nouveau : export CSV des impayés', $this->lanceur($this->u('rado'))[0]['titre']);

        $cloche = NotificationUtilisateur::where('utilisateur_id', $this->u('rado')->id)->where('type', 'annonce')->firstOrFail();
        $this->assertSame('/support', $cloche->lien);
        // Utilisateurs actifs seulement (Mamy est désactivée)
        $this->assertFalse(NotificationUtilisateur::where('utilisateur_id', $this->u('mamy')->id)->exists());
        $this->assertTrue(JournalAudit::where('action', 'annonce_publiee')->exists());
    }

    public function test_ciblage_par_organisation_et_par_role(): void
    {
        $autre = Organisation::create(['code' => 'imf-autre', 'nom' => 'IMF Autre', 'type' => 'imf', 'statut' => 'actif']);
        $zo = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Zo', 'nom' => 'Ny', 'email' => 'zo@autre.mg', 'role_portail' => 'admin_organisation', 'statut' => 'actif']);

        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees([
            'titre' => 'Pour les administrateurs de Fanilo', 'organisation_ids' => [$this->fanilo()->id], 'roles' => ['admin_organisation'],
        ]))->assertSessionHasNoErrors();

        $this->assertCount(1, $this->lanceur($this->u('hery')));
        $this->assertCount(0, $this->lanceur($this->u('rado')), 'Rôle non visé');
        $this->assertCount(0, $this->lanceur($zo), 'Organisation non visée');
        $this->assertSame(1, NotificationUtilisateur::where('type', 'annonce')->count());
    }

    public function test_masquer_une_annonce(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees(['dans_la_cloche' => false]));
        $annonce = Annonce::firstOrFail();

        $this->actingAs($this->u('rado'))->post("/annonces/{$annonce->id}/fermer")->assertRedirect();
        $this->actingAs($this->u('rado'))->post("/annonces/{$annonce->id}/fermer")->assertRedirect(); // sans doublon

        $this->assertCount(0, $this->lanceur($this->u('rado')));
        $this->assertCount(1, $this->lanceur($this->u('hery')), 'Masquée pour Rado seulement');
    }

    public function test_programmee_puis_diffusee_a_son_heure(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees(['debut_le' => now()->addHour()->format('Y-m-d\TH:i')]))
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'programmée'));

        $annonce = Annonce::firstOrFail();
        $this->assertCount(0, $this->lanceur($this->u('rado')));
        $this->assertSame(0, NotificationUtilisateur::where('type', 'annonce')->count());

        $this->travel(61)->minutes();
        $this->artisan('tahiry:diffuser-annonces')->assertSuccessful();
        $this->assertNotNull($annonce->refresh()->diffusee_le);
        $nombre = NotificationUtilisateur::where('type', 'annonce')->count();
        $this->assertGreaterThan(0, $nombre);

        // Relancer la tâche n'envoie pas une seconde fois
        $this->artisan('tahiry:diffuser-annonces');
        $this->assertSame($nombre, NotificationUtilisateur::where('type', 'annonce')->count());
        $this->assertCount(1, $this->lanceur($this->u('rado')));
    }

    public function test_fin_d_affichage_et_retrait(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees(['fin_le' => now()->addMinutes(30)->format('Y-m-d\TH:i'), 'dans_la_cloche' => false]));
        $annonce = Annonce::firstOrFail();
        $this->assertCount(1, $this->lanceur($this->u('rado')));

        $this->travel(31)->minutes();
        $this->assertCount(0, $this->lanceur($this->u('rado')), 'Terminée');
        $this->travelBack();

        $annonce->update(['fin_le' => null]);
        $this->actingAs($this->superAdmin())->post("/admin/annonces/{$annonce->id}/retirer")->assertSessionHas('succes');
        $this->assertCount(0, $this->lanceur($this->u('rado')), 'Retirée');
    }

    public function test_validation_et_lien_externe(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees([
            'titre' => 'ab', 'niveau' => 'urgent', 'lien' => 'javascript:alert(1)', 'debut_le' => now()->format('Y-m-d\TH:i'), 'fin_le' => now()->subDay()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors(['titre', 'niveau', 'lien', 'fin_le']);
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees(['lien' => '//site-externe.example']))->assertSessionHasErrors('lien');

        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees(['lien' => 'https://tahiry.mg/nouveautes', 'libelle_lien' => 'Lire', 'dans_la_cloche' => true]))->assertSessionHasNoErrors();
        $this->assertTrue($this->lanceur($this->u('rado'))[0]['lienExterne']);
        // Dans la cloche, un lien externe mène à l'accueil (la cloche ne redirige jamais hors du portail)
        $this->assertSame('/', NotificationUtilisateur::where('type', 'annonce')->value('lien'));
    }

    public function test_ecran_du_back_office(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/annonces', $this->donnees());
        $this->actingAs($this->superAdmin())->get('/admin/annonces')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Annonces/Index')
                ->where('annonces.0.etat', 'en_cours')
                ->where('annonces.0.organisations', null)
                ->has('organisations'));
    }
}
