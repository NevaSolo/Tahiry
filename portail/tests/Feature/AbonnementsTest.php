<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AbonnementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    public function test_administrateur_et_facturation_voient_l_abonnement(): void
    {
        foreach (['hery@exemple.mg', 'nirina@exemple.mg'] as $email) {
            $this->actingAs($this->u($email))->get('/abonnements')->assertOk();
        }
    }

    public function test_un_utilisateur_simple_ne_voit_pas_l_abonnement(): void
    {
        $this->actingAs($this->u('rado@exemple.mg'))->get('/abonnements')->assertForbidden();
        $this->actingAs($this->u('rado@exemple.mg'))->post('/abonnements/demandes', ['type' => 'renouvellement'])->assertForbidden();
    }

    public function test_l_ecran_affiche_l_offre_en_cours_et_ses_chiffres(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))
            ->get('/abonnements')
            ->assertInertia(fn (Page $page) => $page
                ->component('Abonnements/Index')
                ->where('abonnement.offre', 'Pack Institution')
                ->where('abonnement.prixHt', 1800000)
                ->where('abonnement.prixTtc', 2160000) // TVA 20 %
                ->where('abonnement.joursRestants', 23)
                ->where('abonnement.utilisateursOccupes', 4) // Hery, Rado, Fara, Nirina (Mamy est désactivée)
                ->where('abonnement.utilisateursMax', 25)
                ->has('abonnement.outils', 3)
                ->has('historique', 2)
                ->where('historique.0.etat', 'en_cours')
                ->where('historique.1.etat', 'expire')
                ->has('outilsNonSouscrits', 4)
                ->where('paiement.fictif', true)
            );
    }

    public function test_sans_abonnement_en_vigueur(): void
    {
        Abonnement::query()->update(['statut' => 'suspendu']);

        $this->actingAs($this->u('hery@exemple.mg'))
            ->get('/abonnements')
            ->assertInertia(fn (Page $page) => $page->where('abonnement', null)->where('historique.0.etat', 'suspendu'));
    }

    public function test_pendant_le_delai_de_grace(): void
    {
        Abonnement::whereHas('offre', fn ($q) => $q->where('code', 'pack-institution'))->update(['fin_le' => now()->subDays(2)->toDateString()]);

        $this->actingAs($this->u('hery@exemple.mg'))
            ->get('/abonnements')
            ->assertInertia(fn (Page $page) => $page
                ->where('abonnement.enDelaiDeGrace', true)
                ->where('abonnement.finAcces', now()->addDays(5)->toDateString()));
    }

    public function test_demande_de_renouvellement(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)->from('/abonnements')
            ->post('/abonnements/demandes', ['type' => 'renouvellement', 'message' => 'Pour 12 mois'])
            ->assertRedirect('/abonnements')
            ->assertSessionHas('succes');

        $demande = DemandeAbonnement::firstOrFail();
        $this->assertSame('renouvellement', $demande->type);
        $this->assertSame('Pour 12 mois', $demande->message);
        $this->assertSame($hery->organisation_id, $demande->organisation_id);
        $this->assertTrue(JournalAudit::where('action', 'demande_abonnement')->exists());
    }

    public function test_une_demande_identique_en_cours_n_est_pas_dupliquee(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'ajout_outil', 'outil' => 'kyc']);
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'ajout_outil', 'outil' => 'kyc']);
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'ajout_outil', 'outil' => 'paie']); // autre outil : nouvelle demande

        $this->assertSame(2, DemandeAbonnement::count());
    }

    public function test_ajout_d_un_outil_deja_souscrit_refuse(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))
            ->post('/abonnements/demandes', ['type' => 'ajout_outil', 'outil' => 'recouvrement'])
            ->assertSessionHasErrors('outil');
    }

    public function test_changement_vers_l_offre_actuelle_refuse(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))
            ->post('/abonnements/demandes', ['type' => 'changement_offre', 'offre' => 'pack-institution'])
            ->assertSessionHasErrors('offre');

        $this->actingAs($this->u('hery@exemple.mg'))
            ->post('/abonnements/demandes', ['type' => 'changement_offre', 'offre' => 'pack-entreprise'])
            ->assertSessionHasNoErrors();
    }

    public function test_champs_obligatoires_selon_le_type(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'ajout_outil'])->assertSessionHasErrors('outil');
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'changement_offre'])->assertSessionHasErrors('offre');
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'utilisateurs_supplementaires'])->assertSessionHasErrors('nombre_utilisateurs');
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'utilisateurs_supplementaires', 'nombre_utilisateurs' => 0])->assertSessionHasErrors('nombre_utilisateurs');
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'pirate'])->assertSessionHasErrors('type');
    }

    public function test_les_demandes_apparaissent_sur_l_ecran(): void
    {
        $hery = $this->u('hery@exemple.mg');
        $this->actingAs($hery)->post('/abonnements/demandes', ['type' => 'utilisateurs_supplementaires', 'nombre_utilisateurs' => 10]);

        $this->actingAs($hery)->get('/abonnements')->assertInertia(fn (Page $page) => $page
            ->has('demandes', 1)
            ->where('demandes.0.type', 'utilisateurs_supplementaires')
            ->where('demandes.0.nombreUtilisateurs', 10)
            ->where('demandes.0.statut', 'nouvelle'));
    }
}
