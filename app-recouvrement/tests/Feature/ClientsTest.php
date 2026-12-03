<?php

namespace Tests\Feature;

use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Relance;
use App\Support\ClasseurXlsx;
use Tests\TestCase;
use ZipArchive;

/** Écran « Clients » : clients connus de l'outil et fiche client avec tous ses prêts. */
class ClientsTest extends TestCase
{
    /** Lalao : 2 prêts (un en cours chez Rado au Siège, un régularisé à Antsirabe) ; Soa : 1 prêt à Antsirabe ; un client d'une autre IMF. */
    private function clients(): array
    {
        $lalao = Debiteur::create(['organisation' => 'imf-fanilo', 'numero_client' => 'C-LALAO', 'nom' => 'Rasoanirina Lalao', 'telephone' => '034 12 345 67', 'adresse' => 'Lot IVB 12']);
        $enCours = $this->dossier(['debiteur_id' => $lalao->id, 'numero_pret' => 'P-LALAO-1', 'agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado', 'montant_impaye' => 520000, 'date_premier_impaye' => now()->subDays(65)->toDateString()]);
        $regularise = $this->dossier(['debiteur_id' => $lalao->id, 'numero_pret' => 'P-LALAO-0', 'agence' => 'Agence Antsirabe', 'statut' => Dossier::REGULARISE, 'regularise_le' => now()->subMonth(), 'montant_impaye' => 0]);
        $soa = $this->dossier(['agence' => 'Agence Antsirabe', 'montant_impaye' => 100000], ['nom' => 'Rakoto Soa', 'numero_client' => 'C-SOA']);
        $this->dossier(['organisation' => 'imf-autre'], ['nom' => 'Client autre IMF', 'organisation' => 'imf-autre']);

        Relance::create(['dossier_id' => $enCours->id, 'type' => 'appel', 'resultat' => 'joint', 'commentaire' => 'Paiera vendredi', 'auteur_identifiant' => 'sub-rado', 'auteur_nom' => 'Rado']);
        Paiement::create(['dossier_id' => $regularise->id, 'montant' => 300000, 'date_paiement' => now()->subMonth()->toDateString(), 'auteur_nom' => 'Fara']);

        return compact('lalao', 'enCours', 'regularise', 'soa');
    }

    public function test_liste_des_clients_avec_leurs_prets(): void
    {
        $this->clients();

        $page = $this->connecte()->get('/clients')->assertOk()
            ->assertSee('<h1>Clients</h1>', false)
            ->assertSee('Rasoanirina Lalao')->assertSee('1 en cours')->assertSee('1 régularisé')
            ->assertSee('Rakoto Soa')->assertDontSee('Client autre IMF');
        $page->assertSeeInOrder(['Rakoto Soa', 'Rasoanirina Lalao'], false); // tri par nom

        $this->connecte()->get('/clients?q=P-LALAO-0')->assertSee('Rasoanirina Lalao')->assertDontSee('Rakoto Soa');
        $this->connecte()->get('/clients?q=034+12')->assertSee('Rasoanirina Lalao')->assertDontSee('Rakoto Soa');
        $this->connecte()->get('/clients?tri=impaye')->assertSeeInOrder(['Rasoanirina Lalao', 'Rakoto Soa']);
    }

    public function test_situation_a_jour(): void
    {
        ['enCours' => $enCours] = $this->clients();
        $enCours->update(['statut' => Dossier::REGULARISE, 'regularise_le' => now()]);

        $this->connecte()->get('/clients?situation=regularises')->assertSee('Rasoanirina Lalao')->assertSee('À jour')->assertDontSee('Rakoto Soa');
        $this->connecte()->get('/clients?situation=en_retard')->assertSee('Rakoto Soa')->assertDontSee('Rasoanirina Lalao');
    }

    public function test_portee_agent_et_superviseur(): void
    {
        ['lalao' => $lalao, 'soa' => $soa] = $this->clients();

        // Agent : seulement les clients de ses dossiers, et seulement ses prêts dans la fiche
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/clients')->assertSee('Rasoanirina Lalao')->assertDontSee('Rakoto Soa');
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/clients/{$lalao->id}")->assertOk()->assertSee('P-LALAO-1')->assertDontSee('P-LALAO-0');
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/clients/{$soa->debiteur_id}")->assertNotFound();

        // Superviseur d'Antsirabe : le prêt régularisé de Lalao, pas son prêt du Siège
        $this->connecte('superviseur', 'Agence Antsirabe', 'sub-fara')->get("/clients/{$lalao->id}")->assertOk()->assertSee('P-LALAO-0')->assertDontSee('P-LALAO-1');

        // Autre organisation : introuvable
        $etranger = Debiteur::where('organisation', 'imf-autre')->first();
        $this->connecte()->get("/clients/{$etranger->id}")->assertNotFound();
    }

    public function test_fiche_client(): void
    {
        ['lalao' => $lalao, 'enCours' => $enCours] = $this->clients();

        $this->connecte('lecture', 'Siège', 'sub-lecteur')->get("/clients/{$lalao->id}")->assertOk()
            ->assertSee('Rasoanirina Lalao')->assertSee('Lot IVB 12')->assertSee('tel:0341234567', false)
            ->assertSee('P-LALAO-1')->assertSee('P-LALAO-0')->assertSee('65 j')
            ->assertSee("520\u{202F}000\u{00A0}Ar", false)  // impayé en cours
            ->assertSee("300\u{202F}000\u{00A0}Ar", false)  // total payé
            ->assertSee('Appel · Joint')->assertSee('Paiera vendredi');

        // Lien depuis la fiche du dossier
        $this->connecte()->get("/dossiers/{$enCours->id}")->assertSee('href="'.route('clients.show', $lalao).'"', false);
    }

    public function test_export_excel(): void
    {
        $this->clients();

        $reponse = $this->connecte()->get('/clients/export')->assertOk()->assertHeader('content-type', ClasseurXlsx::TYPE_MIME);
        $zip = new ZipArchive;
        $zip->open($reponse->getFile()->getPathname());
        $feuille = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Rasoanirina Lalao', $feuille);
        $this->assertStringContainsString('<v>520000</v>', $feuille);
        $this->assertStringNotContainsString('Client autre IMF', $feuille);
    }
}
