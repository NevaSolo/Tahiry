<?php

namespace Tests\Feature;

use App\Models\Facture;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Écran Facturation et dernières factures de l'écran Abonnements (données de démo au 01/12/2026). */
class FacturesEcranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-01 08:00'));
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    public function test_les_donnees_de_demo_couvrent_tous_les_etats(): void
    {
        // Janvier à décembre 2026 : payées jusqu'en octobre, novembre en retard, décembre en attente
        $this->assertSame(12, Facture::count());
        $this->assertSame(10, Facture::where('statut', 'payee')->count());
        $this->assertSame('en_retard', Facture::where('numero', 'FAC-2026-0011')->first()->etat());
        $this->assertSame('en_attente', Facture::where('numero', 'FAC-2026-0012')->first()->etat());
    }

    public function test_l_ecran_facturation_et_sa_synthese(): void
    {
        $this->actingAs($this->u('nirina@exemple.mg'))
            ->get('/factures')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Factures/Index')
                ->has('factures.data', 12)
                ->where('factures.data.0.numero', 'FAC-2026-0012')
                ->where('synthese.aReglerNombre', 2)
                ->where('synthese.enRetardNombre', 1)
                ->where('synthese.enRetardTtc', 2160000)
                ->where('editeurFictif', true));
    }

    public function test_filtre_par_etat(): void
    {
        $numeros = fn (string $etat) => collect($this->actingAs($this->u('hery@exemple.mg'))->get("/factures?etat={$etat}")
            ->viewData('page')['props']['factures']['data'])->pluck('numero')->all();

        $this->assertSame(['FAC-2026-0011'], $numeros('en_retard'));
        $this->assertSame(['FAC-2026-0012'], $numeros('en_attente'));
        $this->assertCount(10, $numeros('payee'));
    }

    public function test_un_utilisateur_simple_n_a_pas_acces(): void
    {
        $this->actingAs($this->u('rado@exemple.mg'))->get('/factures')->assertForbidden();
    }

    public function test_seules_les_factures_de_son_organisation_sont_visibles(): void
    {
        $autre = Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'pme']);
        $admin = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Jean', 'nom' => 'Autre', 'email' => 'jean@autre.mg', 'role_portail' => 'admin_organisation']);

        $this->actingAs($admin)->get('/factures')->assertInertia(fn (Page $page) => $page->has('factures.data', 0)->where('synthese.aReglerNombre', 0));
    }

    public function test_l_ecran_abonnements_affiche_les_5_dernieres_factures(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))
            ->get('/abonnements')
            ->assertInertia(fn (Page $page) => $page
                ->has('factures', 5)
                ->where('factures.0.numero', 'FAC-2026-0012')
                ->where('factures.1.etat', 'en_retard'));
    }
}
