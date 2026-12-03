<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dossier;
use Tests\TestCase;

/** Création et modification manuelles d'un dossier (cahier des charges, section 4.2). */
class DossierManuelTest extends TestCase
{
    private function saisie(array $surcharge = []): array
    {
        return $surcharge + [
            'nom' => 'RAKOTOBE Lalao',
            'telephone' => '034 11 222 33',
            'adresse' => 'Ambohipo',
            'numero_pret' => 'PR-M-001',
            'agence' => 'Siège',
            'produit' => 'Crédit commerce',
            'montant_prete' => '2 000 000',
            'impaye_capital' => '300 000',
            'impaye_interets' => '45 000 Ar',
            'impaye_penalites' => '',
            'date_premier_impaye' => now()->subDays(20)->toDateString(),
        ];
    }

    public function test_un_administrateur_cree_un_dossier(): void
    {
        $this->connecte()->get('/dossiers/nouveau')->assertOk()->assertSee('Nouveau dossier');

        $reponse = $this->connecte()->post('/dossiers', $this->saisie());

        $dossier = Dossier::sole();
        $reponse->assertRedirect("/dossiers/{$dossier->id}")->assertSessionHas('succes', 'Dossier créé.');
        $this->assertSame([Dossier::ORIGINE_MANUELLE, 345000, 300000, 2000000, 'imf-fanilo', 'Hery Rakoto'],
            [$dossier->origine, $dossier->montant_impaye, $dossier->impaye_capital, $dossier->montant_prete, $dossier->organisation, $dossier->cree_par_nom]);
        $this->assertSame('M-000001', $dossier->debiteur->numero_client, 'numéro attribué au client saisi sans numéro');
        $this->assertNull($dossier->agent_identifiant);

        $this->connecte()->get("/dossiers/{$dossier->id}")->assertOk()
            ->assertSee('RAKOTOBE Lalao')
            ->assertSee('Dossier créé à la main')
            ->assertSee('Saisi à la main');
    }

    public function test_un_agent_cree_son_propre_dossier_dans_son_agence(): void
    {
        $this->connecte('agent', 'Agence Antsirabe', 'sub-rado', 'Rado Andriana', 'rado@exemple.mg')
            ->post('/dossiers', $this->saisie(['agence' => 'Agence Antsirabe', 'impaye_capital' => '', 'impaye_interets' => '', 'montant_impaye' => '120000']))
            ->assertSessionHasNoErrors();

        $dossier = Dossier::sole();
        $this->assertSame(['sub-rado', 'Rado Andriana', 120000], [$dossier->agent_identifiant, $dossier->agent_nom, $dossier->montant_impaye]);
        $this->assertSame(1, $dossier->affectations()->count());

        // Une autre agence que la sienne est refusée
        $this->connecte('agent', 'Agence Antsirabe', 'sub-rado')
            ->post('/dossiers', $this->saisie(['numero_pret' => 'PR-M-002']))
            ->assertSessionHasErrors(['agence' => 'Choisissez une agence de la liste.']);
    }

    public function test_le_superviseur_choisit_l_agent(): void
    {
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-rado', 'nom' => 'Rado Andriana', 'agence' => 'Siège', 'role' => 'agent']);
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-loin', 'nom' => 'Agent Antsirabe', 'agence' => 'Agence Antsirabe', 'role' => 'agent']);

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara Rasoa')->get('/dossiers/nouveau')
            ->assertSee('Rado Andriana')->assertDontSee('Agent Antsirabe');

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara Rasoa')->post('/dossiers', $this->saisie(['agent' => 'sub-rado']));
        $this->assertSame('sub-rado', Dossier::sole()->agent_identifiant);

        // Un agent hors de son périmètre n'est pas affecté
        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara Rasoa')->post('/dossiers', $this->saisie(['numero_pret' => 'PR-M-9', 'agent' => 'sub-loin']));
        $this->assertNull(Dossier::where('numero_pret', 'PR-M-9')->value('agent_identifiant'));
    }

    public function test_controles_de_saisie(): void
    {
        $this->dossier(['numero_pret' => 'PR-EXISTE']);

        $this->connecte()->post('/dossiers', $this->saisie(['numero_pret' => 'PR-EXISTE']))
            ->assertSessionHasErrors(['numero_pret' => "Ce numéro de prêt existe déjà : ouvrez le dossier existant plutôt que d'en créer un second."]);

        $this->connecte()->post('/dossiers', $this->saisie(['impaye_capital' => 'trois cent mille']))
            ->assertSessionHasErrors(['impaye_capital' => 'Montant illisible : saisissez un nombre en Ariary, par exemple 1 250 000.']);

        $this->connecte()->post('/dossiers', $this->saisie(['impaye_capital' => '', 'impaye_interets' => '']))
            ->assertSessionHasErrors(['montant_impaye' => 'Indiquez le montant impayé (total, ou capital, intérêts et pénalités).']);

        $this->connecte()->post('/dossiers', $this->saisie(['date_premier_impaye' => now()->addDay()->toDateString(), 'nom' => '']))
            ->assertSessionHasErrors(['date_premier_impaye', 'nom']);

        $this->assertSame(1, Dossier::count());
    }

    public function test_le_meme_numero_de_pret_est_permis_dans_une_autre_organisation(): void
    {
        $this->dossier(['numero_pret' => 'PR-M-001', 'organisation' => 'autre-imf']);

        $this->connecte()->post('/dossiers', $this->saisie())->assertSessionHasNoErrors();
        $this->assertSame(2, Dossier::count());
    }

    public function test_un_client_existant_est_retrouve_par_son_numero(): void
    {
        $existant = $this->dossier([], ['numero_client' => 'CL-777', 'nom' => 'Ancien nom']);

        $this->connecte()->post('/dossiers', $this->saisie(['numero_client' => 'CL-777']));

        $nouveau = Dossier::where('numero_pret', 'PR-M-001')->first();
        $this->assertSame($existant->debiteur_id, $nouveau->debiteur_id);
        $this->connecte()->get("/dossiers/{$nouveau->id}")->assertSee('Autres prêts du client')->assertSee($existant->numero_pret);
    }

    public function test_la_modification_est_journalisee(): void
    {
        $this->connecte()->post('/dossiers', $this->saisie());
        $dossier = Dossier::sole();

        $this->connecte()->get("/dossiers/{$dossier->id}/modifier")->assertOk()->assertSee("300\u{202F}000", false);

        $this->connecte()->put("/dossiers/{$dossier->id}", $this->saisie(['numero_pret' => null, 'telephone' => '032 99 888 77', 'impaye_interets' => '50000']))
            ->assertRedirect("/dossiers/{$dossier->id}")
            ->assertSessionHas('succes', 'Dossier modifié (3 champs).');

        $this->assertSame([350000, '032 99 888 77'], [$dossier->fresh()->montant_impaye, $dossier->debiteur->fresh()->telephone]);
        $journal = $dossier->modifications()->pluck('nouvelle_valeur', 'champ')->all();
        $this->assertSame(['telephone', 'impaye_interets', 'montant_impaye'], array_keys($journal));
        $this->assertSame("50\u{202F}000\u{00A0}Ar", $journal['impaye_interets']);
        $this->assertSame("45\u{202F}000\u{00A0}Ar", $dossier->modifications()->where('champ', 'impaye_interets')->value('ancienne_valeur'));

        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee('Intérêts impayés')->assertSee('034 11 222 33 → 032 99 888 77');

        // Rien de changé
        $this->connecte()->put("/dossiers/{$dossier->id}", $this->saisie(['numero_pret' => null, 'telephone' => '032 99 888 77', 'impaye_interets' => '50000']))
            ->assertSessionHas('succes', 'Aucune modification.');
    }

    public function test_un_dossier_importe_ne_se_modifie_pas_a_la_main(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->get("/dossiers/{$dossier->id}/modifier")->assertForbidden()->assertSee('il se met à jour au prochain import');
        $this->connecte()->put("/dossiers/{$dossier->id}", $this->saisie(['numero_pret' => null]))->assertForbidden();
        $this->connecte()->get("/dossiers/{$dossier->id}")->assertDontSee('/modifier');
    }

    public function test_la_lecture_seule_ne_cree_rien(): void
    {
        $this->connecte('lecture')->get('/dossiers/nouveau')->assertForbidden();
        $this->connecte('lecture')->post('/dossiers', $this->saisie())->assertForbidden();
        $this->connecte('lecture')->get('/impayes')->assertDontSee('+ Nouveau prêt')->assertDontSee('+ Dossier d');
        $this->assertSame(0, Dossier::count());
    }
}
