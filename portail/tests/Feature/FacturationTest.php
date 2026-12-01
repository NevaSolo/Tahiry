<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Facture;
use App\Models\Offre;
use App\Models\Organisation;
use App\Services\Facturation;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/** Émission des factures : montants, prorata, numérotation, immutabilité. */
class FacturationTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;
    private Abonnement $abonnement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 08:00'));
        $this->seed(CatalogueSeeder::class);

        $this->organisation = Organisation::create(['code' => 'imf-test', 'nom' => 'IMF Test', 'type' => 'imf', 'nif' => '1234567890', 'stat' => '11111 22 2026 0 00001', 'adresse' => 'Toamasina']);
        $this->abonnement = $this->abonnement('pack-institution', '2026-01-01', '2026-12-24');
    }

    private function abonnement(string $offre, string $debut, string $fin, ?Organisation $organisation = null): Abonnement
    {
        return Abonnement::create([
            'organisation_id' => ($organisation ?? $this->organisation)->id,
            'offre_id' => Offre::where('code', $offre)->value('id'),
            'debut_le' => $debut, 'fin_le' => $fin, 'jours_grace' => 7, 'statut' => 'actif',
        ]);
    }

    private function facturation(): Facturation
    {
        return app(Facturation::class);
    }

    public function test_mois_complet(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));

        $this->assertSame('FAC-2026-0001', $f->numero);
        $this->assertSame(1800000, $f->montant_ht);
        $this->assertSame(360000, $f->montant_tva);   // 20 %
        $this->assertSame(2160000, $f->montant_ttc);
        $this->assertSame('2026-11-01', $f->periode_debut->toDateString());
        $this->assertSame('2026-11-30', $f->periode_fin->toDateString());
        $this->assertSame('2026-11-01', $f->emise_le->toDateString());
        $this->assertSame('2026-11-16', $f->echeance_le->toDateString()); // 15 jours
        $this->assertSame('Abonnement Pack Institution : mois de novembre 2026', $f->lignes_json[0]['libelle']);
        $this->assertSame('Outils inclus : Recouvrement, Analyse crédit IA, Rapprochement', $f->lignes_json[0]['detail']);
    }

    public function test_mois_incomplet_au_prorata_des_jours(): void
    {
        // Abonnement jusqu'au 24/12 : 24 jours sur 31
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-12-01'));

        $this->assertSame(1393548, $f->montant_ht);   // 1 800 000 × 24 / 31 = 1 393 548,39
        $this->assertSame(278710, $f->montant_tva);   // 278 709,6 arrondi
        $this->assertSame(1672258, $f->montant_ttc);
        $this->assertSame('2026-12-24', $f->periode_fin->toDateString());
        $this->assertStringContainsString('du 01/12/2026 au 24/12/2026 (24 jours sur 31)', $f->lignes_json[0]['libelle']);
    }

    public function test_mois_hors_abonnement_non_facture(): void
    {
        $this->assertNull($this->facturation()->facturerMois($this->abonnement, Carbon::parse('2027-01-01')));
        $this->assertNull($this->facturation()->facturerMois($this->abonnement, Carbon::parse('2025-12-01')));
    }

    public function test_abonnement_suspendu_non_facture(): void
    {
        $this->abonnement->update(['statut' => 'suspendu']);

        $this->assertNull($this->facturation()->facturerMois($this->abonnement->fresh(), Carbon::parse('2026-11-01')));
    }

    public function test_pas_de_doublon_si_relance(): void
    {
        $premiere = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));
        $seconde = $this->facturation()->facturerMois($this->abonnement->fresh(), Carbon::parse('2026-11-01'));

        $this->assertSame($premiere->id, $seconde->id);
        $this->assertSame(1, Facture::count());
    }

    public function test_numerotation_continue_tous_clients_confondus_et_remise_a_zero_par_annee(): void
    {
        $autre = Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'pme']);
        $abonnementAutre = $this->abonnement('recouvrement-seul', '2026-06-01', '2027-05-31', $autre);

        $numeros = [
            $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-10-01'))->numero,
            $this->facturation()->facturerMois($abonnementAutre, Carbon::parse('2026-10-01'))->numero,
            $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'))->numero,
            $this->facturation()->facturerMois($abonnementAutre, Carbon::parse('2027-01-01'))->numero,
        ];

        $this->assertSame(['FAC-2026-0001', 'FAC-2026-0002', 'FAC-2026-0003', 'FAC-2027-0001'], $numeros);
    }

    public function test_offre_annuelle_facturee_une_fois_par_an_au_mois_anniversaire(): void
    {
        Offre::where('code', 'pack-entreprise')->update(['cycle_facturation' => 'annuel']);
        $annuel = $this->abonnement('pack-entreprise', '2026-03-15', '2027-03-14');

        $this->assertNull($this->facturation()->facturerMois($annuel, Carbon::parse('2026-04-01')));
        $f = $this->facturation()->facturerMois($annuel, Carbon::parse('2026-03-01'));

        $this->assertSame(450000 * 12, $f->montant_ht);
        $this->assertSame('2026-03-15', $f->periode_debut->toDateString());
        $this->assertSame('2027-02-28', $f->periode_fin->toDateString());
    }

    public function test_coordonnees_figees_a_l_emission(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));
        $this->organisation->update(['nif' => '9999999999', 'adresse' => 'Nouvelle adresse']);

        $f->refresh();
        $this->assertSame('1234567890', $f->client_json['nif']);
        $this->assertSame('Toamasina', $f->client_json['adresse']);
        $this->assertTrue($f->editeur_json['fictif']);
        $this->assertSame(config('tahiry.editeur.nif'), $f->editeur_json['nif']);
    }

    public function test_une_facture_emise_ne_se_modifie_pas_et_ne_se_supprime_pas(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));

        try {
            $f->update(['montant_ht' => 1]);
            $this->fail('La modification du montant aurait dû être refusée');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $f->delete();
    }

    public function test_paiement_et_etats(): void
    {
        $novembre = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));
        $decembre = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-12-01'));

        $this->assertSame('en_retard', $novembre->etat());   // échéance 16/11 dépassée au 01/12
        $this->assertSame('en_attente', $decembre->etat());  // échéance 16/12

        $this->facturation()->marquerPayee($novembre, 'mvola', 'MP261201.1234');
        $novembre->refresh();

        $this->assertSame('payee', $novembre->etat());
        $this->assertSame('mvola', $novembre->moyen_paiement);
        $this->assertSame('2026-12-01', $novembre->payee_le->toDateString());
    }

    public function test_annulation_puis_nouvelle_facture_sans_trou_de_numerotation(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));
        $this->facturation()->annuler($f, 'Erreur de période');

        $nouvelle = $this->facturation()->facturerMois($this->abonnement->fresh(), Carbon::parse('2026-11-01'));

        $this->assertSame('annulee', $f->fresh()->statut);
        $this->assertSame('FAC-2026-0002', $nouvelle->numero, 'le numéro annulé reste attribué');
    }

    public function test_une_facture_payee_ne_s_annule_pas(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));
        $this->facturation()->marquerPayee($f, 'virement');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->facturation()->annuler($f->fresh(), 'Trop tard');
    }

    public function test_commande_de_generation_mensuelle(): void
    {
        $this->artisan('tahiry:generer-factures', ['mois' => '2026-11'])
            ->expectsOutputToContain('FAC-2026-0001 · IMF Test · 2 160 000 Ar TTC · échéance 16/11/2026')
            ->expectsOutputToContain('11/2026 : 1 facture(s) émise(s), 0 déjà existante(s).')
            ->assertSuccessful();

        $this->artisan('tahiry:generer-factures', ['mois' => '2026-11'])
            ->expectsOutputToContain('11/2026 : 0 facture(s) émise(s), 1 déjà existante(s).')
            ->assertSuccessful();

        $this->artisan('tahiry:generer-factures', ['mois' => '2026-13'])->assertExitCode(2);
    }

    public function test_commande_d_enregistrement_d_un_paiement(): void
    {
        $f = $this->facturation()->facturerMois($this->abonnement, Carbon::parse('2026-11-01'));

        $this->artisan('tahiry:facture-payee', ['numero' => $f->numero, '--moyen' => 'orange_money', '--reference' => 'OM-42', '--date' => '2026-11-20'])
            ->assertSuccessful();

        $f->refresh();
        $this->assertSame('payee', $f->statut);
        $this->assertSame('2026-11-20', $f->payee_le->toDateString());

        $this->artisan('tahiry:facture-payee', ['numero' => 'FAC-0000-0000'])->assertFailed();
        $this->artisan('tahiry:facture-payee', ['numero' => $f->numero, '--moyen' => 'bitcoin'])->assertFailed();
    }
}
