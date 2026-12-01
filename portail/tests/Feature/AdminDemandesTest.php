<?php

namespace Tests\Feature;

use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Notifications\DemandeTraitee;
use App\Notifications\NouvelleDemande;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Back-office éditeur, lot 3 : suivi des demandes de démonstration et d'évolution d'abonnement. */
class AdminDemandesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Notification::fake();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function hery(): Utilisateur
    {
        return Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
    }

    private function fanilo(): Organisation
    {
        return Organisation::where('code', 'imf-fanilo')->firstOrFail();
    }

    private function demandeAbonnement(array $surcharge = []): DemandeAbonnement
    {
        return DemandeAbonnement::create($surcharge + [
            'organisation_id' => $this->fanilo()->id,
            'utilisateur_id' => $this->hery()->id,
            'type' => 'utilisateurs_supplementaires',
            'nombre_utilisateurs' => 5,
            'message' => 'Nouvelle agence à Toamasina',
        ]);
    }

    private function demandeDemo(): DemandeDemo
    {
        return DemandeDemo::create([
            'organisation_id' => $this->fanilo()->id,
            'utilisateur_id' => $this->hery()->id,
            'outil_id' => Outil::where('code', 'kyc')->value('id'),
            'message' => 'Pour notre service conformité',
        ]);
    }

    // --- Alerte de l'équipe ---

    public function test_une_nouvelle_demande_previent_l_equipe_tahiry(): void
    {
        $kyc = Outil::where('code', 'kyc')->firstOrFail();
        DemandeDemo::where('outil_id', $kyc->id)->delete();

        $this->actingAs($this->hery())->post("/outils/{$kyc->code}/demande-demo", ['message' => 'Démo svp'])->assertSessionHas('succes');
        $this->actingAs($this->hery())->post('/abonnements/demandes', ['type' => 'utilisateurs_supplementaires', 'nombre_utilisateurs' => 3]);

        Notification::assertSentTo($this->superAdmin(), NouvelleDemande::class, fn ($n) => $n->demande instanceof DemandeDemo);
        Notification::assertSentTo($this->superAdmin(), NouvelleDemande::class, fn ($n) => $n->demande instanceof DemandeAbonnement);
        Notification::assertNotSentTo($this->hery(), NouvelleDemande::class);
    }

    public function test_e_mail_a_l_equipe(): void
    {
        $demande = $this->demandeDemo();
        $html = (new NouvelleDemande($demande))->toMail($this->superAdmin())->render();

        $this->assertStringContainsString('IMF Fanilo', $html);
        $this->assertStringContainsString('Conformité KYC', $html);
        $this->assertStringContainsString('hery@exemple.mg', $html);
        $this->assertStringContainsString('/admin/demandes?onglet=demos&amp;demande='.$demande->id, $html);
    }

    // --- Écran ---

    public function test_ecran_reserve_au_super_admin_et_pastille(): void
    {
        $this->demandeDemo();

        $this->actingAs($this->hery())->get('/admin/demandes')->assertForbidden();
        $this->actingAs($this->hery())->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('backOffice', null));

        $nouvelles = DemandeDemo::where('statut', 'nouvelle')->count() + DemandeAbonnement::where('statut', 'nouvelle')->count();
        $this->actingAs($this->superAdmin())->get('/admin/demandes')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Demandes/Index')
                ->where('onglet', 'demos')
                ->where('backOffice.demandesNouvelles', $nouvelles)
                ->where('compteurs.demos', DemandeDemo::whereIn('statut', DemandeDemo::STATUTS_OUVERTS)->count()));
    }

    public function test_lien_de_l_e_mail_ouvre_la_demande(): void
    {
        $demande = $this->demandeAbonnement();

        $this->actingAs($this->superAdmin())->get("/admin/demandes?onglet=abonnement&demande={$demande->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('demandeOuverte.id', $demande->id)
                ->where('demandeOuverte.demandeur.email', 'hery@exemple.mg')
                ->where('demandeOuverte.libelle', 'Utilisateurs supplémentaires · +5 utilisateurs'));
    }

    // --- Suivi ---

    public function test_faire_avancer_une_demo_la_prend_en_charge(): void
    {
        $demande = $this->demandeDemo();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/admin/demandes/demos/{$demande->id}", [
            'statut' => 'contactee', 'note_interne' => 'Rappeler lundi, décideur = DG',
        ])->assertSessionHas('succes');

        $demande->refresh();
        $this->assertSame('contactee', $demande->statut);
        $this->assertSame($admin->id, $demande->assignee_a, 'Prise en charge automatique');

        $trace = JournalAudit::where('action', 'demande_suivie')->latest('id')->firstOrFail();
        $this->assertSame($this->fanilo()->id, $trace->organisation_id);
        $this->assertStringNotContainsString('DG', json_encode([$trace->avant_json, $trace->apres_json]), 'La note interne ne va pas dans le journal');

        $this->actingAs($admin)->patch("/admin/demandes/demos/{$demande->id}", ['statut' => 'gagnee']);
        $this->assertNotNull($demande->refresh()->traitee_le);
        $this->actingAs($admin)->patch("/admin/demandes/demos/{$demande->id}", ['statut' => 'statut-inconnu'])->assertSessionHasErrors('statut');
    }

    public function test_on_ne_peut_confier_une_demande_qu_a_l_equipe(): void
    {
        $demande = $this->demandeDemo();

        $this->actingAs($this->superAdmin())->patch("/admin/demandes/demos/{$demande->id}", ['assignee_a' => $this->hery()->id])
            ->assertSessionHasErrors('assignee_a');
    }

    public function test_refuser_exige_une_reponse_et_previent_le_demandeur(): void
    {
        $demande = $this->demandeAbonnement();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/admin/demandes/abonnement/{$demande->id}", ['statut' => 'refusee'])->assertSessionHasErrors('reponse');
        Notification::assertNothingSentTo($this->hery());

        $this->actingAs($admin)->patch("/admin/demandes/abonnement/{$demande->id}", [
            'statut' => 'refusee', 'reponse' => 'Le Pack Institution est déjà illimité au-delà de 50 utilisateurs.', 'note_interne' => 'Client mécontent',
        ])->assertSessionHas('succes');

        $demande->refresh();
        $this->assertSame($admin->id, $demande->traitee_par);
        $this->assertNotNull($demande->traitee_le);
        Notification::assertSentTo($this->hery(), DemandeTraitee::class, fn ($n) => $n->demande->is($demande));

        // Le client voit la réponse, jamais la note interne
        $this->actingAs($this->hery())->get('/abonnements')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('demandes.0.reponse', 'Le Pack Institution est déjà illimité au-delà de 50 utilisateurs.')
                ->missing('demandes.0.noteInterne'));
        $this->assertStringNotContainsString('mécontent', $this->actingAs($this->hery())->get('/abonnements')->getContent());
    }

    public function test_e_mail_au_demandeur(): void
    {
        $demande = $this->demandeAbonnement(['statut' => 'traitee', 'reponse' => 'Votre limite passe à 55 utilisateurs dès aujourd’hui.']);
        $mail = (new DemandeTraitee($demande))->toMail($this->hery());

        $this->assertSame('Votre demande (utilisateurs supplémentaires) est traitée', $mail->subject);
        $this->assertStringContainsString('Votre limite passe à 55 utilisateurs', $mail->render());
    }

    public function test_rouvrir_une_demande_efface_la_date_de_cloture(): void
    {
        $demande = $this->demandeAbonnement();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/admin/demandes/abonnement/{$demande->id}", ['statut' => 'traitee', 'reponse' => 'Fait.']);
        $this->actingAs($admin)->patch("/admin/demandes/abonnement/{$demande->id}", ['statut' => 'en_cours']);

        $this->assertNull($demande->refresh()->traitee_le);
        Notification::assertSentToTimes($this->hery(), DemandeTraitee::class, 1);
    }

    // --- De la demande à l'abonnement ---

    public function test_formulaire_d_abonnement_prerempli_depuis_la_demande(): void
    {
        $demande = $this->demandeAbonnement();
        $courant = $this->fanilo()->abonnementEnVigueur;

        $this->actingAs($this->superAdmin())->get("/admin/organisations/{$this->fanilo()->id}?demande={$demande->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('aTraiter.demande_id', $demande->id)
                ->where('aTraiter.offre_id', $courant->offre_id)
                ->where('aTraiter.debut_le', Carbon::today()->toDateString())
                ->where('aTraiter.remplacer', true)
                ->where('aTraiter.max_utilisateurs', $courant->limiteUtilisateurs() ? $courant->limiteUtilisateurs() + 5 : null));
    }

    public function test_enregistrer_l_abonnement_clot_la_demande(): void
    {
        $demande = $this->demandeAbonnement(['type' => 'renouvellement', 'nombre_utilisateurs' => null]);
        $fanilo = $this->fanilo();
        $courant = $fanilo->abonnementEnVigueur;

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/abonnements", [
            'offre_id' => $courant->offre_id, 'debut_le' => $courant->fin_le->copy()->addDay()->toDateString(), 'duree_mois' => 12,
            'jours_grace' => 7, 'remplacer' => false, 'facturer' => false, 'demande_id' => $demande->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('succes', fn ($m) => str_contains($m, 'demande du client est close'));

        $demande->refresh();
        $this->assertSame('traitee', $demande->statut);
        $this->assertStringContainsString('est enregistré du', $demande->reponse);
        Notification::assertSentTo($this->hery(), DemandeTraitee::class);
    }

    public function test_une_demande_d_une_autre_organisation_est_refusee(): void
    {
        $demande = $this->demandeAbonnement();
        $autre = Organisation::create(['code' => 'imf-autre', 'nom' => 'IMF Autre', 'type' => 'imf', 'statut' => 'actif']);

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$autre->id}/abonnements", [
            'offre_id' => Offre::where('code', 'pack-entreprise')->value('id'), 'debut_le' => Carbon::today()->toDateString(), 'duree_mois' => 12,
            'jours_grace' => 7, 'demande_id' => $demande->id,
        ])->assertSessionHasErrors('demande_id');

        $this->assertSame('nouvelle', $demande->refresh()->statut);
    }
}
