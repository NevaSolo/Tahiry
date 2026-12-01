<?php

namespace Tests\Feature;

use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\Abonnement;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Back-office éditeur, lot 2 : abonnements et factures. */
class AdminAbonnementsFacturesTest extends TestCase
{
    use RefreshDatabase;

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

    private function fanilo(): Organisation
    {
        return Organisation::where('code', 'imf-fanilo')->firstOrFail();
    }

    private function nouvelleOrganisation(): Organisation
    {
        return Organisation::create(['code' => 'imf-soa', 'nom' => 'IMF Soa', 'type' => 'imf', 'statut' => 'actif']);
    }

    private function offre(string $code): Offre
    {
        return Offre::where('code', $code)->firstOrFail();
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + [
            'offre_id' => $this->offre('pack-entreprise')->id,
            'debut_le' => Carbon::today()->toDateString(),
            'duree_mois' => 12,
            'max_utilisateurs' => null,
            'jours_grace' => 7,
            'remplacer' => false,
            'facturer' => true,
        ];
    }

    private function factureEnAttente(): Facture
    {
        return Facture::where('organisation_id', $this->fanilo()->id)->where('statut', 'en_attente')->orderBy('numero')->firstOrFail();
    }

    // --- Accès ---

    public function test_reserve_au_super_admin(): void
    {
        $hery = Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
        $facture = $this->factureEnAttente();

        $this->actingAs($hery)->get('/admin/factures')->assertForbidden();
        $this->actingAs($hery)->post("/admin/organisations/{$this->fanilo()->id}/abonnements", $this->donnees())->assertForbidden();
        $this->actingAs($hery)->post("/admin/factures/{$facture->numero}/paiement", ['moyen' => 'mvola', 'payee_le' => Carbon::today()->toDateString()])->assertForbidden();
        $this->assertSame('en_attente', $facture->refresh()->statut);
    }

    // --- Abonnements ---

    public function test_attribuer_un_abonnement_ouvre_les_outils_et_emet_la_premiere_facture(): void
    {
        $soa = $this->nouvelleOrganisation();
        $this->assertCount(0, OutilsSouscrits::pour($soa));

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees())
            ->assertSessionHasNoErrors()->assertSessionHas('succes');

        $a = Abonnement::where('organisation_id', $soa->id)->firstOrFail();
        $this->assertSame(Carbon::today()->addMonthsNoOverflow(12)->subDay()->toDateString(), $a->fin_le->toDateString());
        $this->assertSame($a->id, $soa->refresh()->abonnementEnVigueur?->id);
        $this->assertNotEmpty(OutilsSouscrits::pour($soa));

        $facture = Facture::where('abonnement_id', $a->id)->firstOrFail();
        $this->assertSame(Carbon::today()->startOfMonth()->toDateString(), $facture->emise_le->toDateString());
        $this->assertTrue(JournalAudit::where('action', 'abonnement_attribue')->where('organisation_id', $soa->id)->exists());
    }

    public function test_abonnement_futur_sans_facture_immediate(): void
    {
        $soa = $this->nouvelleOrganisation();

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees([
            'debut_le' => Carbon::today()->addMonth()->startOfMonth()->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertNull($soa->refresh()->abonnementEnVigueur, 'Pas encore commencé');
        $this->assertSame(0, Facture::where('organisation_id', $soa->id)->count());
    }

    public function test_chevauchement_refuse_sans_remplacement(): void
    {
        $fanilo = $this->fanilo();
        $avant = $fanilo->abonnements()->count();

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/abonnements", $this->donnees())
            ->assertSessionHasErrors('debut_le');

        $this->assertSame($avant, $fanilo->abonnements()->count());
    }

    public function test_renouvellement_a_la_suite_de_l_abonnement_en_cours(): void
    {
        $fanilo = $this->fanilo();
        $courant = $fanilo->abonnementEnVigueur;
        $debut = $courant->fin_le->copy()->addDay();

        $this->actingAs($this->superAdmin())->get("/admin/organisations/{$fanilo->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('prochainDebut', $debut->toDateString())->has('offres')->has('factures'));

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/abonnements", $this->donnees([
            'offre_id' => $courant->offre_id, 'debut_le' => $debut->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame($courant->fin_le->toDateString(), $courant->refresh()->fin_le->toDateString(), 'L’abonnement en cours est intact');
        $this->assertTrue($fanilo->abonnements()->whereDate('debut_le', $debut)->exists());
    }

    public function test_changement_d_offre_en_cours_de_periode(): void
    {
        $fanilo = $this->fanilo();
        $courant = $fanilo->abonnementEnVigueur;
        $debut = Carbon::today()->addDays(10);

        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$fanilo->id}/abonnements", $this->donnees([
            'debut_le' => $debut->toDateString(), 'remplacer' => true,
        ]))->assertSessionHasNoErrors()->assertSessionHas('succes');

        $this->assertSame($debut->copy()->subDay()->toDateString(), $courant->refresh()->fin_le->toDateString());
        $this->assertTrue(JournalAudit::where('action', 'abonnement_raccourci')->where('entite_id', $courant->id)->exists());
    }

    public function test_suspendre_ferme_les_outils_puis_reactiver(): void
    {
        $fanilo = $this->fanilo();
        $courant = $fanilo->abonnementEnVigueur;
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/abonnements/{$courant->id}/suspendre", [])->assertSessionHasErrors('motif');

        $this->actingAs($admin)->post("/admin/abonnements/{$courant->id}/suspendre", ['motif' => 'Impayé FAC-2026-0011'])->assertSessionHas('succes');
        $this->assertNull($fanilo->refresh()->abonnementEnVigueur);
        $this->assertCount(0, OutilsSouscrits::pour($fanilo));

        $this->actingAs($admin)->post("/admin/abonnements/{$courant->id}/reactiver")->assertSessionHas('succes');
        $this->assertSame($courant->id, $fanilo->refresh()->abonnementEnVigueur?->id);
    }

    public function test_annuler_un_abonnement_facture_est_refuse(): void
    {
        $courant = $this->fanilo()->abonnementEnVigueur;
        $this->assertTrue(Facture::where('abonnement_id', $courant->id)->exists());

        $this->actingAs($this->superAdmin())->post("/admin/abonnements/{$courant->id}/annuler")->assertSessionHasErrors('abonnement');
        $this->assertSame('actif', $courant->refresh()->statut);

        // Un abonnement saisi par erreur, sans facture, s'annule
        $soa = $this->nouvelleOrganisation();
        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees(['facturer' => false]));
        $a = Abonnement::where('organisation_id', $soa->id)->firstOrFail();
        $this->actingAs($this->superAdmin())->post("/admin/abonnements/{$a->id}/annuler")->assertSessionHas('succes');
        $this->assertSame('annule', $a->refresh()->statut);
    }

    // --- Factures ---

    public function test_liste_des_factures_et_filtres(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin/factures')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Factures/Index')
                ->where('factures.total', Facture::count())
                ->where('totaux.aEncaisserTtc', (int) Facture::where('statut', 'en_attente')->sum('montant_ttc')));

        $enRetard = Facture::where('statut', 'en_attente')->whereDate('echeance_le', '<', Carbon::today())->count();
        $this->actingAs($this->superAdmin())->get('/admin/factures?etat=en_retard')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('factures.total', $enRetard));
    }

    public function test_enregistrer_un_paiement(): void
    {
        $facture = $this->factureEnAttente();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/factures/{$facture->numero}/paiement", ['moyen' => 'bitcoin', 'payee_le' => Carbon::today()->toDateString()])
            ->assertSessionHasErrors('moyen');
        $this->actingAs($admin)->post("/admin/factures/{$facture->numero}/paiement", ['moyen' => 'mvola', 'payee_le' => Carbon::tomorrow()->toDateString()])
            ->assertSessionHasErrors('payee_le');

        $this->actingAs($admin)->post("/admin/factures/{$facture->numero}/paiement", [
            'moyen' => 'mvola', 'reference' => 'MP261201.1234.A56789', 'payee_le' => Carbon::today()->toDateString(),
        ])->assertSessionHas('succes');

        $facture->refresh();
        $this->assertSame('payee', $facture->statut);
        $this->assertSame('mvola', $facture->moyen_paiement);
        $this->assertSame('MP261201.1234.A56789', $facture->reference_paiement);
        $this->assertTrue(JournalAudit::where('action', 'facture_payee')->where('organisation_id', $facture->organisation_id)->where('utilisateur_id', $admin->id)->exists());
    }

    public function test_annuler_une_facture(): void
    {
        $facture = $this->factureEnAttente();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/factures/{$facture->numero}/annulation", ['motif' => ''])->assertSessionHasErrors('motif');
        $this->actingAs($admin)->post("/admin/factures/{$facture->numero}/annulation", ['motif' => 'Erreur d’offre'])->assertSessionHas('succes');

        $this->assertSame('annulee', $facture->refresh()->statut);
        $this->assertSame('Erreur d’offre', $facture->motif_annulation);
    }

    public function test_une_facture_payee_ne_s_annule_pas(): void
    {
        $payee = Facture::where('statut', 'payee')->firstOrFail();

        $this->actingAs($this->superAdmin())->post("/admin/factures/{$payee->numero}/annulation", ['motif' => 'Essai d’annulation'])
            ->assertSessionHasErrors('facture');
        $this->assertSame('payee', $payee->refresh()->statut);
    }

    public function test_lancer_la_facturation_du_mois_sans_doublon(): void
    {
        $soa = $this->nouvelleOrganisation();
        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees(['facturer' => false]));
        $mois = Carbon::today()->format('Y-m');

        $this->actingAs($this->superAdmin())->post('/admin/factures/generer', ['mois' => Carbon::today()->addMonth()->format('Y-m')])
            ->assertSessionHasErrors('mois');

        $this->actingAs($this->superAdmin())->post('/admin/factures/generer', ['mois' => $mois])->assertSessionHas('succes');
        $nombre = Facture::count();
        $this->assertSame(1, Facture::where('organisation_id', $soa->id)->count());

        $this->actingAs($this->superAdmin())->post('/admin/factures/generer', ['mois' => $mois])->assertSessionHas('succes');
        $this->assertSame($nombre, Facture::count(), 'Relancer ne crée pas de doublon');
        $this->assertTrue(JournalAudit::where('action', 'factures_generees')->exists());
    }

    public function test_changement_d_offre_signale_la_facture_a_revoir(): void
    {
        // Abonnement mensuel depuis le 1er du mois, facture du mois entier émise
        $soa = $this->nouvelleOrganisation();
        $debutMois = Carbon::today()->startOfMonth();
        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees(['debut_le' => $debutMois->toDateString()]));
        $factureDuMois = Facture::where('organisation_id', $soa->id)->firstOrFail();

        // Changement d'offre le 16 : la facture couvre encore du 16 à la fin du mois
        $this->actingAs($this->superAdmin())->post("/admin/organisations/{$soa->id}/abonnements", $this->donnees([
            'offre_id' => $this->offre('pack-institution')->id, 'debut_le' => $debutMois->copy()->addDays(15)->toDateString(), 'remplacer' => true, 'facturer' => false,
        ]))->assertSessionHasNoErrors()->assertSessionHas('erreur', fn ($m) => str_contains($m, $factureDuMois->numero));

        // Procédure indiquée : annuler, relancer le mois → deux factures au prorata
        $this->actingAs($this->superAdmin())->post("/admin/factures/{$factureDuMois->numero}/annulation", ['motif' => 'Changement d’offre au 16']);
        $this->actingAs($this->superAdmin())->post('/admin/factures/generer', ['mois' => $debutMois->format('Y-m')]);

        $nouvelles = Facture::where('organisation_id', $soa->id)->where('statut', 'en_attente')->orderBy('periode_debut')->get();
        $this->assertCount(2, $nouvelles);
        $this->assertSame($debutMois->copy()->addDays(14)->toDateString(), $nouvelles[0]->periode_fin->toDateString());
        $this->assertSame($debutMois->copy()->addDays(15)->toDateString(), $nouvelles[1]->periode_debut->toDateString());
    }

    public function test_le_super_admin_ouvre_le_pdf_de_n_importe_quelle_facture(): void
    {
        $facture = $this->factureEnAttente();

        $this->actingAs($this->superAdmin())->get("/factures/{$facture->numero}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
