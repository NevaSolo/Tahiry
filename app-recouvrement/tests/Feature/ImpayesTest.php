<?php

namespace Tests\Feature;

use App\Models\Dossier;
use Tests\TestCase;

/** Écran Impayés : portée par rôle et agence, filtres, priorité, export (cahier des charges, sections 3 et 4.3). */
class ImpayesTest extends TestCase
{
    private Dossier $siegeRado;

    private Dossier $siegeLibre;

    private Dossier $antsirabe;

    private Dossier $autreOrganisation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siegeRado = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado Andriana'], ['nom' => 'Client Siège Rado']);
        $this->siegeLibre = $this->dossier([], ['nom' => 'Client Siège libre']);
        $this->antsirabe = $this->dossier(['agence' => 'Agence Antsirabe'], ['nom' => 'Client Antsirabe']);
        $this->autreOrganisation = $this->dossier(['organisation' => 'autre-imf'], ['nom' => 'Client autre IMF']);
    }

    public function test_l_administrateur_voit_toute_son_organisation_et_elle_seule(): void
    {
        $this->connecte()->get('/impayes')->assertOk()
            ->assertSee('Client Siège Rado')->assertSee('Client Siège libre')->assertSee('Client Antsirabe')
            ->assertDontSee('Client autre IMF')
            ->assertSee('+ Nouveau prêt')->assertSee('+ Dossier d');

        $this->connecte()->get("/dossiers/{$this->autreOrganisation->id}")->assertNotFound();
        $this->connecte()->post("/dossiers/{$this->autreOrganisation->id}/relances", ['type' => 'appel', 'resultat' => 'joint'])->assertNotFound();
    }

    public function test_le_superviseur_voit_son_agence(): void
    {
        $this->connecte('superviseur', 'Agence Antsirabe', 'sub-fara')->get('/impayes')->assertOk()
            ->assertSee('Client Antsirabe')->assertDontSee('Client Siège Rado')->assertDontSee('Client Siège libre')
            ->assertSee("Dossiers de l'agence Agence Antsirabe", false);

        $this->connecte('superviseur', 'Agence Antsirabe', 'sub-fara')->get("/dossiers/{$this->siegeLibre->id}")->assertNotFound();
    }

    public function test_l_agent_voit_ses_dossiers(): void
    {
        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado Andriana')->get('/impayes')->assertOk()
            ->assertSee('Client Siège Rado')->assertDontSee('Client Siège libre')->assertDontSee('Client Antsirabe')
            ->assertSee('Vos dossiers');

        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$this->siegeRado->id}")->assertOk();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$this->siegeLibre->id}")->assertNotFound();
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$this->siegeLibre->id}/paiements", ['montant' => '1', 'date_paiement' => now()->toDateString(), 'moyen' => 'especes'])->assertNotFound();
    }

    public function test_un_role_inconnu_ne_voit_rien(): void
    {
        $this->connecte('role-futur')->get('/impayes')->assertOk()->assertDontSee('Client Siège')->assertDontSee('+ Nouveau prêt')->assertDontSee('+ Dossier d');
    }

    public function test_filtres(): void
    {
        $ancien = $this->dossier(['date_premier_impaye' => now()->subDays(200)->toDateString()], ['nom' => 'Client très ancien']);
        $this->siegeLibre->update(['statut' => Dossier::REGULARISE]);

        $this->connecte()->get('/impayes?tranche=180%2B')->assertSee('Client très ancien')->assertDontSee('Client Siège Rado');
        $this->connecte()->get('/impayes?tranche=31-60')->assertSee('Client Siège Rado')->assertDontSee('Client très ancien');
        $this->connecte()->get('/impayes?q=antsir')->assertSee('Client Antsirabe')->assertDontSee('Client Siège Rado');
        $this->connecte()->get('/impayes?q='.$this->siegeRado->numero_pret)->assertSee('Client Siège Rado')->assertDontSee('Client Antsirabe');
        $this->connecte()->get('/impayes?agence=Agence+Antsirabe')->assertSee('Client Antsirabe')->assertDontSee('Client Siège Rado');
        $this->connecte()->get('/impayes?agent=aucun')->assertSee('Client Antsirabe')->assertDontSee('Client Siège Rado');
        $this->connecte()->get('/impayes?agent=sub-rado')->assertSee('Client Siège Rado')->assertDontSee('Client Antsirabe');
        // Les régularisés sortent de la liste par défaut
        $this->connecte()->get('/impayes')->assertDontSee('Client Siège libre');
        $this->connecte()->get('/impayes?statut=regularise')->assertSee('Client Siège libre')->assertDontSee('Client Antsirabe');

        $this->siegeRado->update(['derniere_action_le' => now()->subDays(2)]);
        $this->connecte()->get('/impayes?sans_action=7')->assertDontSee('Client Siège Rado')->assertSee('Client Antsirabe');

        $this->connecte()->get('/impayes?tranche=inexistante')->assertSessionHasErrors('tranche');
        $this->assertTrue((bool) $ancien);
    }

    public function test_tri_par_priorite_retard_fois_montant(): void
    {
        // 45 j × 500 000 pour les dossiers de base ; 10 j × 5 000 000 = 50 M ; 300 j × 100 000 = 30 M
        $this->dossier(['montant_impaye' => 5000000, 'date_premier_impaye' => now()->subDays(10)->toDateString()], ['nom' => 'Gros récent']);
        $this->dossier(['montant_impaye' => 100000, 'date_premier_impaye' => now()->subDays(300)->toDateString()], ['nom' => 'Petit ancien']);

        $this->connecte()->get('/impayes')->assertSeeInOrder(['Gros récent', 'Petit ancien', 'Client Siège Rado']);
        $this->connecte()->get('/impayes?tri=retard')->assertSeeInOrder(['Petit ancien', 'Client Siège Rado', 'Gros récent']);
        $this->connecte()->get('/impayes?tri=montant')->assertSeeInOrder(['Gros récent', 'Client Siège Rado', 'Petit ancien']);
    }

    public function test_indicateurs(): void
    {
        $this->connecte()->get('/impayes')
            ->assertSee('Dossiers en cours')
            ->assertSee("1\u{202F}500\u{202F}000\u{00A0}Ar", false); // 3 dossiers × 500 000, hors autre organisation
    }

    public function test_export_excel_dans_la_portee(): void
    {
        $reponse = $this->connecte('superviseur', 'Siège', 'sub-fara')->get('/impayes/export')->assertOk()
            ->assertHeader('Content-Type', \App\Support\ClasseurXlsx::TYPE_MIME);

        $zip = new \ZipArchive;
        $zip->open($reponse->getFile()->getPathname());
        $feuille = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('<t>N° de prêt</t>', $feuille);
        $this->assertStringContainsString('Client Siège Rado', $feuille);
        $this->assertStringContainsString('<v>500000</v>', $feuille);
        $this->assertStringNotContainsString('Client Antsirabe', $feuille);
        $this->assertStringNotContainsString('Client autre IMF', $feuille);
    }

    public function test_liste_vide(): void
    {
        Dossier::query()->delete();

        $this->connecte()->get('/impayes')->assertSee('Aucun dossier en impayé.')->assertSee("Importez l'état des impayés", false);
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/impayes')->assertSee("Aucun dossier ne vous est affecté pour l'instant.", false);
    }
}
