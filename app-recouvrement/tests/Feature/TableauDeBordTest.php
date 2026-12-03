<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\Import;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use Tests\TestCase;

/** Tableau de bord (lot 3, cahier des charges section 4.1). */
class TableauDeBordTest extends TestCase
{
    /** Portefeuille d'exemple : 1 000 000 Ar d'impayé en cours dans IMF Fanilo, plus des dossiers qui ne doivent pas compter. */
    private function portefeuille(): array
    {
        $recent = $this->dossier(['montant_impaye' => 300000, 'date_premier_impaye' => now()->subDays(10)->toDateString()], ['nom' => 'Client récent']);
        $moyen = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado'], ['nom' => 'Client moyen']); // 500 000 Ar, 45 j
        $ancien = $this->dossier(['montant_impaye' => 200000, 'date_premier_impaye' => now()->subDays(120)->toDateString(), 'agence' => 'Agence Antsirabe'], ['nom' => 'Client ancien']);

        // Ne comptent pas dans l'impayé en cours : autre organisation, dossier régularisé ce mois-ci
        $this->dossier(['organisation' => 'imf-autre', 'montant_impaye' => 9000000], ['nom' => 'Client étranger']);
        $this->dossier(['statut' => Dossier::REGULARISE, 'regularise_le' => now(), 'montant_impaye' => 150000], ['nom' => 'Client sorti']);

        // Paiements : seul celui du mois, non annulé, compte
        Paiement::create(['dossier_id' => $moyen->id, 'montant' => 50000, 'date_paiement' => now()->toDateString(), 'moyen' => 'mvola']);
        Paiement::create(['dossier_id' => $moyen->id, 'montant' => 10000, 'date_paiement' => now()->toDateString(), 'moyen' => 'especes', 'annule_le' => now(), 'motif_annulation' => 'Erreur']);
        Paiement::create(['dossier_id' => $moyen->id, 'montant' => 70000, 'date_paiement' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'moyen' => 'especes']);

        return compact('recent', 'moyen', 'ancien');
    }

    private function donnees(string $role = 'administrateur', ?string $agence = 'Siège', string $identifiant = 'sub-hery'): array
    {
        return $this->connecte($role, $agence, $identifiant)->get('/')->assertOk()->viewData('donnees');
    }

    public function test_indicateurs_de_l_administrateur(): void
    {
        $this->portefeuille();
        $d = $this->donnees();

        $this->assertSame(['nombre' => 3, 'montant' => 1000000], $d['encours']);
        $this->assertSame(70.0, $d['par30'], 'PAR 30 sur l’impayé : (500 000 + 200 000) / 1 000 000');
        $this->assertSame(20.0, $d['par90']);
        $this->assertSame(['nombre' => 1, 'montant' => 300000], array_intersect_key($d['tranches']['1-30'], array_flip(['nombre', 'montant'])));
        $this->assertSame(30.0, $d['tranches']['1-30']['part']);
        $this->assertSame(1, $d['tranches']['91-180']['nombre']);
        $this->assertSame(['paiements' => 50000, 'nombrePaiements' => 1, 'sortis' => 150000, 'nombreSortis' => 1], $d['recupere']);
        $this->assertSame(1, $d['aFaire']['a_signaler'], 'Plus de 90 jours : à signaler au superviseur');
        $this->assertSame(2, $d['aFaire']['non_affectes']);
        $this->assertSame(3, $d['aFaire']['jamais_relances']);
        $this->assertSame(['Siège', 'Agence Antsirabe'], array_column($d['parAgence'], 'agence'));
    }

    public function test_portee_du_superviseur_et_de_l_agent(): void
    {
        $this->portefeuille();

        $superviseur = $this->donnees('superviseur', 'Agence Antsirabe', 'sub-fara');
        $this->assertSame(['nombre' => 1, 'montant' => 200000], $superviseur['encours']);
        $this->assertSame(100.0, $superviseur['par90']);
        $this->assertSame([], $superviseur['parAgence'], 'Une seule agence : pas de tableau par agence');

        $agent = $this->donnees('agent', 'Siège', 'sub-rado');
        $this->assertSame(['nombre' => 1, 'montant' => 500000], $agent['encours']);
        $this->assertSame(50000, $agent['recupere']['paiements']);
        $this->assertArrayNotHasKey('non_affectes', $agent['aFaire'], 'Un agent n’affecte pas de dossiers');
    }

    public function test_promesses_et_actions_du_jour(): void
    {
        ['recent' => $recent, 'moyen' => $moyen, 'ancien' => $ancien] = $this->portefeuille();
        Relance::create(['dossier_id' => $recent->id, 'type' => 'appel', 'resultat' => 'joint', 'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery']);
        $recent->update(['derniere_action_le' => now()]);

        $promesse = fn (Dossier $d, string $statut, $echeance, $statutLe = null) => Promesse::create([
            'dossier_id' => $d->id, 'montant' => 100000, 'echeance' => $echeance, 'statut' => $statut, 'statut_le' => $statutLe,
        ]);
        $promesse($recent, Promesse::EN_COURS, now()->toDateString());
        // Date passée d'un jour : encore dans le délai de tolérance (3 jours), donc toujours « en cours »
        $promesse($moyen, Promesse::EN_COURS, now()->subDay()->toDateString());
        // Date passée depuis 6 jours : rompue à l'ouverture du tableau de bord (comme la tâche du matin)
        $promesse($recent, Promesse::EN_COURS, now()->subDays(6)->toDateString());
        $promesse($ancien, Promesse::TENUE, now()->subDays(2)->toDateString(), now());
        $promesse($ancien, Promesse::TENUE_PARTIE, now()->subDays(3)->toDateString(), now());
        $promesse($moyen, Promesse::ROMPUE, now()->subDays(4)->toDateString(), now());

        $d = $this->donnees();
        $this->assertSame(1, $d['aFaire']['promesses_jour']);
        $this->assertSame(1, $d['aFaire']['promesses_retard']);
        $this->assertSame(2, $d['aFaire']['jamais_relances']);
        $this->assertSame(2, $d['aFaire']['sans_action']);
        // 1 tenue + ½ tenue en partie sur 4 promesses arrivées à échéance (dont celle rompue à l'ouverture)
        $this->assertSame(['tenues' => 1, 'partielles' => 1, 'rompues' => 2, 'taux' => 38], $d['promesses']);
    }

    public function test_page_et_liens_vers_les_listes_filtrees(): void
    {
        $this->portefeuille();
        $html = $this->connecte()->get('/')->assertOk()
            ->assertSee('<h1>Tableau de bord</h1>', false)
            ->assertSee('PAR 30')->assertSee('70 %')
            ->assertSee('Plus de 90 jours de retard')
            ->getContent();

        $this->assertStringContainsString(route('impayes', ['jours_min' => 90, 'tri' => 'retard']), html_entity_decode($html));
        $this->assertStringContainsString(route('impayes', ['tranche' => '1-30']), html_entity_decode($html));

        // Les liens mènent bien aux bons dossiers
        $this->connecte()->get('/impayes?jours_min=90')->assertSee('Client ancien')->assertDontSee('Client moyen');
        $this->connecte()->get('/impayes?jamais_relance=1')->assertSee('Client récent');
    }

    public function test_alerte_si_le_dernier_import_est_ancien(): void
    {
        $this->portefeuille();
        Import::create(['organisation' => 'imf-fanilo', 'nom_fichier' => 'etat.csv', 'statut' => Import::VALIDE, 'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery', 'valide_le' => now()->subDays(10)]);

        $this->connecte()->get('/')->assertSee('Le dernier import date du')->assertSee('Importer l’état du jour');
    }

    public function test_sans_dossier(): void
    {
        $this->connecte()->get('/')->assertOk()->assertSee('Aucun dossier pour l’instant.')->assertSee('Importez l’état des impayés');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/')->assertSee('Les dossiers apparaîtront après le premier import');
    }
}
