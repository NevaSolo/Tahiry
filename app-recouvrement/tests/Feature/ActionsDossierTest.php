<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use Tests\TestCase;

/** Relances, paiements, régularisation et affectation (cahier des charges, sections 4.4 et 4.5). */
class ActionsDossierTest extends TestCase
{
    public function test_relance_avec_date_et_auteur_automatiques(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/relances", [
            'type' => 'appel', 'resultat' => 'injoignable', 'commentaire' => 'Messagerie.',
            'auteur_nom' => 'Quelqu\'un d\'autre', 'cree_le' => '2020-01-01 00:00:00', // ignorés
        ])->assertSessionHas('succes', 'Relance enregistrée.');

        $relance = Relance::sole();
        $this->assertSame(['appel', 'injoignable', 'Hery Rakoto', 'sub-hery'], [$relance->type, $relance->resultat, $relance->auteur_nom, $relance->auteur_identifiant]);
        $this->assertTrue($relance->cree_le->isToday());
        $this->assertNotNull($dossier->fresh()->derniere_action_le);

        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee('Appel · Injoignable')->assertSee('Messagerie.');
    }

    public function test_relance_avec_promesse_de_paiement(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/relances", ['type' => 'visite', 'resultat' => 'promesse'])
            ->assertSessionHasErrors(['montant_promis' => 'Indiquez le montant promis.', 'date_promise' => 'Indiquez la date promise.']);

        $this->connecte()->post("/dossiers/{$dossier->id}/relances", [
            'type' => 'visite', 'resultat' => 'promesse', 'montant_promis' => '150 000', 'date_promise' => now()->addDays(10)->toDateString(),
        ])->assertSessionHasNoErrors();

        $promesse = Promesse::sole();
        $this->assertSame([150000, Relance::sole()->id, 'en_cours'], [$promesse->montant, $promesse->relance_id, $promesse->statut]);
        $this->connecte()->get('/impayes?promesse=1')->assertSee($dossier->debiteur->nom);

        // Les champs de promesse sont ignorés pour un autre résultat
        $this->connecte()->post("/dossiers/{$dossier->id}/relances", ['type' => 'appel', 'resultat' => 'refus', 'montant_promis' => 'n\'importe quoi'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Promesse::count());
    }

    public function test_paiement_impute_sur_penalites_interets_puis_capital(): void
    {
        $dossier = $this->dossier(); // capital 400 000, intérêts 80 000, pénalités 20 000

        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", [
            'montant' => '50 000', 'date_paiement' => now()->toDateString(), 'moyen' => 'mvola', 'reference' => 'MP2612',
        ])->assertSessionHas('succes');

        $dossier->refresh();
        $this->assertSame([0, 50000, 400000, 450000], [$dossier->impaye_penalites, $dossier->impaye_interets, $dossier->impaye_capital, $dossier->montant_impaye]);
        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee('MVola')->assertSee('réf. MP2612');
    }

    public function test_controles_du_paiement(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => '600000', 'date_paiement' => now()->toDateString(), 'moyen' => 'especes'])
            ->assertSessionHasErrors(['montant' => "Le montant dépasse l'impayé du dossier (500\u{202F}000\u{00A0}Ar)."]);
        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => '1000', 'date_paiement' => now()->addDay()->toDateString(), 'moyen' => 'bitcoin'])
            ->assertSessionHasErrors(['date_paiement', 'moyen']);

        $this->assertSame(0, Paiement::count());
    }

    public function test_le_solde_regularise_le_dossier_et_l_annulation_le_rouvre(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => '500000', 'date_paiement' => now()->toDateString(), 'moyen' => 'virement']);
        $this->assertSame([Dossier::REGULARISE, 0], [$dossier->fresh()->statut, $dossier->fresh()->montant_impaye]);

        $paiement = Paiement::sole();
        $this->connecte()->post("/paiements/{$paiement->id}/annuler", ['motif' => ''])->assertSessionHasErrors('motif');
        $this->connecte()->post("/paiements/{$paiement->id}/annuler", ['motif' => 'Virement rejeté par la banque'])->assertSessionHas('succes', 'Paiement annulé.');

        $dossier->refresh();
        $this->assertSame([Dossier::EN_COURS, 500000, 400000, 80000, 20000],
            [$dossier->statut, $dossier->montant_impaye, $dossier->impaye_capital, $dossier->impaye_interets, $dossier->impaye_penalites]);
        $this->assertNotNull($paiement->fresh()->annule_le, 'le paiement est conservé, annulé');
        $this->assertSame(1, Paiement::count());

        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee('Virement rejeté par la banque');
        // Une seconde annulation est refusée
        $this->connecte()->post("/paiements/{$paiement->id}/annuler", ['motif' => 'Encore une fois'])->assertSessionHasErrors('motif');
    }

    public function test_un_agent_n_annule_que_ses_propres_paiements(): void
    {
        $dossier = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado']);
        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => '1000', 'date_paiement' => now()->toDateString(), 'moyen' => 'especes']);

        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado')
            ->post('/paiements/'.Paiement::sole()->id.'/annuler', ['motif' => 'Je me suis trompé'])
            ->assertForbidden();
    }

    public function test_regularisation_manuelle(): void
    {
        $importe = $this->dossier(['agent_identifiant' => 'sub-rado']);
        $manuel = $this->dossier(['agent_identifiant' => 'sub-rado', 'origine' => Dossier::ORIGINE_MANUELLE]);

        // Un agent ne régularise pas un dossier importé (c'est le prochain import qui le fait)
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$importe->id}/regulariser")->assertForbidden();
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$manuel->id}/regulariser")->assertSessionHas('succes');
        $this->connecte()->post("/dossiers/{$importe->id}/regulariser")->assertSessionHas('succes');

        $this->assertSame([Dossier::REGULARISE, Dossier::REGULARISE], [$importe->fresh()->statut, $manuel->fresh()->statut]);
        $this->assertSame('Régularisé', $importe->modifications()->value('nouvelle_valeur'));
    }

    public function test_affectation_par_un_superviseur(): void
    {
        $dossier = $this->dossier();
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-rado', 'nom' => 'Rado Andriana', 'agence' => 'Siège', 'role' => 'agent']);
        Agent::create(['organisation' => 'autre-imf', 'identifiant' => 'sub-etranger', 'nom' => 'Autre IMF', 'agence' => 'Siège', 'role' => 'agent']);

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara')->post("/dossiers/{$dossier->id}/affecter", ['agent' => 'sub-rado'])
            ->assertSessionHas('succes', 'Dossier affecté à Rado Andriana.');
        $this->assertSame('sub-rado', $dossier->fresh()->agent_identifiant);

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara')->post("/dossiers/{$dossier->id}/affecter", ['agent' => 'sub-etranger'])
            ->assertSessionHasErrors('agent');
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$dossier->id}/affecter", ['agent' => ''])->assertForbidden();

        $this->connecte()->post("/dossiers/{$dossier->id}/affecter", ['agent' => ''])->assertSessionHas('succes', 'Le dossier n\'est plus affecté.');
        $this->assertNull($dossier->fresh()->agent_identifiant);
        $this->assertSame(2, $dossier->affectations()->count());
    }

    public function test_la_lecture_seule_ne_peut_rien_enregistrer(): void
    {
        $dossier = $this->dossier();

        $this->connecte('lecture')->get("/dossiers/{$dossier->id}")->assertOk()->assertDontSee('Enregistrer une relance');
        $this->connecte('lecture')->post("/dossiers/{$dossier->id}/relances", ['type' => 'appel', 'resultat' => 'joint'])->assertForbidden();
        $this->connecte('lecture')->post("/dossiers/{$dossier->id}/paiements", ['montant' => '1000', 'date_paiement' => now()->toDateString(), 'moyen' => 'especes'])->assertForbidden();
        $this->connecte('lecture')->post("/dossiers/{$dossier->id}/regulariser")->assertForbidden();

        $this->assertSame([0, 0], [Relance::count(), Paiement::count()]);
    }

    public function test_affectation_par_lot_limitee_a_la_portee(): void
    {
        $siege1 = $this->dossier();
        $siege2 = $this->dossier();
        $antsirabe = $this->dossier(['agence' => 'Agence Antsirabe']);
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-rado', 'nom' => 'Rado Andriana', 'agence' => 'Siège', 'role' => 'agent']);

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara')->get('/impayes')->assertSee('id="form-lot"', false);
        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara')
            ->post('/dossiers/affecter', ['dossiers' => [$siege1->id, $siege2->id, $antsirabe->id], 'agent' => 'sub-rado'])
            ->assertSessionHas('succes', '2 dossier(s) affecté(s) à Rado Andriana.');

        $this->assertSame(['sub-rado', 'sub-rado', null], [$siege1->fresh()->agent_identifiant, $siege2->fresh()->agent_identifiant, $antsirabe->fresh()->agent_identifiant]);
        $this->assertSame(1, $siege1->affectations()->count());

        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara')->post('/dossiers/affecter', ['dossiers' => [$siege1->id], 'agent' => ''])
            ->assertSessionHas('succes', '1 dossier(s) désaffecté(s).');
        $this->connecte()->post('/dossiers/affecter', ['agent' => 'sub-rado'])->assertSessionHasErrors(['dossiers' => 'Cochez au moins un dossier.']);
        $this->connecte('agent', 'Siège', 'sub-rado')->post('/dossiers/affecter', ['dossiers' => [$siege1->id], 'agent' => 'sub-rado'])->assertForbidden();
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/impayes')->assertDontSee('id="form-lot"', false);
    }
}
