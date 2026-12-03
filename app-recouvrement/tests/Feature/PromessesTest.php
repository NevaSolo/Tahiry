<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\Import;
use App\Models\Paiement;
use App\Models\Promesse;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Promesses tenues, tenues en partie, rompues (cahier des charges, section 4.5 ; tolérance de 3 jours). */
class PromessesTest extends TestCase
{
    private function promettre(Dossier $dossier, int $montant, int $dansJours, string $role = 'administrateur', string $identifiant = 'sub-hery'): Promesse
    {
        $this->connecte($role, 'Siège', $identifiant)->post("/dossiers/{$dossier->id}/relances", [
            'type' => 'appel', 'resultat' => 'promesse', 'montant_promis' => $montant, 'date_promise' => now()->addDays($dansJours)->toDateString(),
        ])->assertSessionHasNoErrors();

        return Promesse::latest('id')->first();
    }

    private function payer(Dossier $dossier, int $montant): void
    {
        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => $montant, 'date_paiement' => now()->toDateString(), 'moyen' => 'mvola'])
            ->assertSessionHasNoErrors();
    }

    public function test_tenue_des_que_le_montant_promis_est_paye(): void
    {
        $dossier = $this->dossier();
        $promesse = $this->promettre($dossier, 200000, 5);

        $this->payer($dossier, 150000);
        $this->assertSame([Promesse::EN_COURS, 150000], [$promesse->fresh()->statut, (int) $promesse->fresh()->montant_paye]);

        $this->payer($dossier, 50000);
        $this->assertSame([Promesse::TENUE, 200000], [$promesse->fresh()->statut, (int) $promesse->fresh()->montant_paye]);
        $this->assertNotNull($promesse->fresh()->statut_le);

        // Annuler un paiement : la promesse n'est plus tenue
        $this->connecte()->post('/paiements/'.Paiement::latest('id')->first()->id.'/annuler', ['motif' => 'Saisi en double']);
        $this->assertSame(Promesse::EN_COURS, $promesse->fresh()->statut);
    }

    public function test_rompue_ou_tenue_en_partie_apres_la_tolerance(): void
    {
        $sansPaiement = $this->dossier();
        $partiel = $this->dossier();
        $rompue = $this->promettre($sansPaiement, 100000, 2);
        $partie = $this->promettre($partiel, 100000, 2);
        $this->payer($partiel, 40000);

        // Date promise + 3 jours : encore dans le délai
        $this->travelTo(now()->addDays(5));
        $this->artisan('recouvrement:promesses')->assertSuccessful();
        $this->assertSame([Promesse::EN_COURS, Promesse::EN_COURS], [$rompue->fresh()->statut, $partie->fresh()->statut]);

        $this->travelTo(now()->addDay());
        $this->artisan('recouvrement:promesses')->expectsOutput('2 promesse(s) mise(s) à jour.')->assertSuccessful();
        $this->assertSame(Promesse::ROMPUE, $rompue->fresh()->statut);
        $this->assertSame([Promesse::TENUE_PARTIE, 40000], [$partie->fresh()->statut, (int) $partie->fresh()->montant_paye]);

        $this->connecte()->get("/dossiers/{$sansPaiement->id}")->assertSee('Promesse rompue');
    }

    public function test_un_paiement_hors_delai_ne_compte_pas(): void
    {
        $dossier = $this->dossier();
        $promesse = $this->promettre($dossier, 100000, 1);

        $this->travelTo(now()->addDays(10));
        $this->payer($dossier, 100000);

        $this->assertSame(Promesse::ROMPUE, $promesse->fresh()->statut);
    }

    public function test_la_page_promesses_rompt_aussi_les_promesses_echues(): void
    {
        $dossier = $this->dossier();
        $promesse = $this->promettre($dossier, 100000, 0);

        $this->travelTo(now()->addDays(4));
        $this->connecte()->get('/promesses?onglet=rompues')->assertOk()->assertSee($dossier->debiteur->nom);
        $this->assertSame(Promesse::ROMPUE, $promesse->fresh()->statut);
    }

    public function test_paiement_constate_a_l_import(): void
    {
        $dossier = $this->dossier(['numero_pret' => 'PR-IMP', 'montant_impaye' => 500000]);
        $promesse = $this->promettre($dossier, 120000, 7);

        $chemin = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($chemin, "N° de prêt;N° client;Nom;Agence;Total impayé;Date du premier impayé\n"
            ."PR-IMP;{$dossier->debiteur->numero_client};{$dossier->debiteur->nom};Siège;350000;".now()->subDays(45)->format('d/m/Y'));
        $this->connecte()->post('/imports', ['fichier' => new UploadedFile($chemin, 'etat.csv', 'text/csv', null, true)]);
        $this->connecte()->post('/imports/'.Import::latest('id')->first()->id.'/valider');

        $this->assertSame([Promesse::TENUE, 150000], [$promesse->fresh()->statut, (int) $promesse->fresh()->montant_paye]);
    }

    public function test_une_nouvelle_promesse_remplace_la_precedente(): void
    {
        $dossier = $this->dossier();
        $premiere = $this->promettre($dossier, 100000, 3);
        $seconde = $this->promettre($dossier, 80000, 10);

        $this->assertSame([Promesse::REMPLACEE, Promesse::EN_COURS], [$premiere->fresh()->statut, $seconde->fresh()->statut]);
        $this->payer($dossier, 80000);
        $this->assertSame([Promesse::REMPLACEE, Promesse::TENUE], [$premiere->fresh()->statut, $seconde->fresh()->statut]);
    }

    public function test_ecran_promesses_par_onglet_et_dans_la_portee(): void
    {
        $aujourdhui = $this->dossier(['agent_identifiant' => 'sub-rado'], ['nom' => 'Promet aujourdhui']);
        $plusTard = $this->dossier([], ['nom' => 'Promet plus tard']);
        $tenue = $this->dossier([], ['nom' => 'A tenu parole']);
        $this->promettre($aujourdhui, 100000, 0);
        $this->promettre($plusTard, 100000, 10);
        $this->promettre($tenue, 50000, 3);
        $this->payer($tenue, 50000);

        $this->connecte()->get('/promesses')->assertOk()
            ->assertSee('Promet aujourdhui')->assertDontSee('Promet plus tard')
            ->assertSee('Aujourd&#039;hui', false);
        $this->connecte()->get('/promesses?onglet=a_venir')->assertSee('Promet plus tard')->assertDontSee('Promet aujourdhui');
        $this->connecte()->get('/promesses?onglet=tenues')->assertSee('A tenu parole')->assertSee('100 %');

        // Un agent ne voit que les promesses de ses dossiers
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/promesses?onglet=a_venir')->assertDontSee('Promet plus tard');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/promesses')->assertSee('Promet aujourdhui');
    }
}
