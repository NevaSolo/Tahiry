<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\EtatDossier;
use App\Models\Import;
use App\Models\Lettre;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use App\Services\Contexte;
use App\Services\Rapports;
use App\Support\ClasseurXlsx;
use Carbon\CarbonImmutable;
use Tests\TestCase;
use ZipArchive;

/** Rapports par agent et par agence, évolution du PAR, exports Excel (lot 3, cahier des charges section 4.7). */
class RapportsTest extends TestCase
{
    /**
     * Rado (Siège) : 2 dossiers, dont un à plus de 90 jours ; Lova (Antsirabe) : 1 dossier ; 1 dossier sans agent ;
     * 1 dossier d'une autre organisation.
     */
    private function portefeuille(): array
    {
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-rado', 'nom' => 'Rado Andria', 'agence' => 'Siège', 'role' => 'agent']);
        $r1 = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado A.']);
        $r2 = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado A.', 'montant_impaye' => 300000, 'date_premier_impaye' => now()->subDays(120)->toDateString()]);
        $lova = $this->dossier(['agent_identifiant' => 'sub-lova', 'agent_nom' => 'Lova R.', 'agence' => 'Agence Antsirabe', 'montant_impaye' => 200000, 'date_premier_impaye' => now()->subDays(10)->toDateString()]);
        $libre = $this->dossier(['montant_impaye' => 100000, 'date_premier_impaye' => now()->subDays(5)->toDateString()]);
        $etranger = $this->dossier(['organisation' => 'imf-autre', 'agent_identifiant' => 'sub-rado']);

        // Paiements : 2 ce mois-ci pour Rado (dont un annulé), 1 le mois dernier, 1 pour Lova, 1 hors organisation
        Paiement::create(['dossier_id' => $r1->id, 'montant' => 50000, 'date_paiement' => now()->toDateString()]);
        Paiement::create(['dossier_id' => $r1->id, 'montant' => 9000, 'date_paiement' => now()->toDateString(), 'annule_le' => now(), 'motif_annulation' => 'Erreur']);
        Paiement::create(['dossier_id' => $r2->id, 'montant' => 70000, 'date_paiement' => now()->subMonthNoOverflow()->startOfMonth()->toDateString()]);
        Paiement::create(['dossier_id' => $lova->id, 'montant' => 20000, 'date_paiement' => now()->toDateString()]);
        Paiement::create(['dossier_id' => $etranger->id, 'montant' => 999000, 'date_paiement' => now()->toDateString()]);

        // Prêt de Rado sorti de l'état des impayés ce mois-ci
        $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado A.', 'statut' => Dossier::REGULARISE, 'regularise_le' => now(), 'montant_impaye' => 80000]);

        // Relances : 2 par Rado, 1 par la superviseure Fara sur un dossier de Rado, 1 le mois dernier
        foreach ([[$r1, 'sub-rado', 'Rado A.'], [$r2, 'sub-rado', 'Rado A.'], [$r1, 'sub-fara', 'Fara Rasoa']] as [$d, $id, $nom]) {
            Relance::create(['dossier_id' => $d->id, 'type' => 'appel', 'resultat' => 'joint', 'auteur_identifiant' => $id, 'auteur_nom' => $nom]);
        }
        Relance::create(['dossier_id' => $r1->id, 'type' => 'visite', 'resultat' => 'joint', 'auteur_identifiant' => 'sub-rado', 'auteur_nom' => 'Rado A.', 'cree_le' => now()->subMonthsNoOverflow(2)]);
        Lettre::create(['organisation' => 'imf-fanilo', 'dossier_id' => $r2->id, 'modele' => 'relance_1', 'reference' => 'LR-2026-00001',
            'montant_impaye' => 300000, 'jours_retard' => 120, 'auteur_identifiant' => 'sub-fara', 'auteur_nom' => 'Fara Rasoa']);

        // Promesses de Rado : 1 tenue, 1 tenue en partie, 1 rompue ce mois-ci ; 1 tenue le mois dernier (hors période)
        foreach ([[Promesse::TENUE, now()], [Promesse::TENUE_PARTIE, now()], [Promesse::ROMPUE, now()], [Promesse::TENUE, now()->subMonthsNoOverflow(2)]] as [$statut, $le]) {
            Promesse::create(['dossier_id' => $r1->id, 'montant' => 10000, 'echeance' => now()->toDateString(), 'statut' => $statut, 'statut_le' => $le]);
        }

        return compact('r1', 'r2', 'lova', 'libre');
    }

    private function contexte(string $role = 'administrateur', ?string $agence = null): Contexte
    {
        return new Contexte('imf-fanilo', 'IMF Fanilo', 'sub-x', 'X', null, $role, $agence, self::AGENCES);
    }

    private function calculer(string $role = 'administrateur', ?string $agence = null, ?string $filtreAgence = null): array
    {
        return app(Rapports::class)->calculer($this->contexte($role, $agence), CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today(), $filtreAgence);
    }

    public function test_indicateurs_par_agent_et_par_agence(): void
    {
        $this->portefeuille();
        $d = $this->calculer();
        $t = $d['total'];

        $this->assertSame(50000 + 20000 + 80000, $t['recupere'], 'Paiements du mois non annulés + prêt sorti');
        $this->assertSame(2, $t['nombrePaiements']);
        $this->assertSame(3, $t['relances'], 'Relance de l’avant-dernier mois exclue');
        $this->assertSame(1, $t['lettres']);
        $this->assertSame(50, $t['taux'], '1 tenue + ½ partielle sur 3');
        $this->assertSame(1100000, $t['montant']);
        $this->assertSame(round(800000 / 1100000 * 100, 1), $t['par30']);
        $this->assertSame(round(300000 / 1100000 * 100, 1), $t['par90']);

        $agents = collect($d['parAgent'])->keyBy('nom');
        $this->assertSame('Rado Andria', $d['parAgent'][0]['nom'], 'Nom de la table des agents ; trié par montant récupéré');
        $this->assertSame(130000, $agents['Rado Andria']['recupere']);
        $this->assertSame(2, $agents['Rado Andria']['relances'], 'Relances comptées pour leur auteur');
        $this->assertSame(1, $agents['Fara Rasoa']['relances']);
        $this->assertSame(1, $agents['Fara Rasoa']['lettres']);
        $this->assertSame(0, $agents['Fara Rasoa']['nombre'], 'Fara n’a pas de portefeuille');
        $this->assertSame(50, $agents['Rado Andria']['taux']);
        $this->assertSame(2, $agents['Rado Andria']['nombre']);
        $this->assertSame(1, $agents['Non affectés']['nombre']);
        $this->assertSame(20000, $agents['Lova R.']['recupere'], 'Nom repris du dossier');

        $agences = collect($d['parAgence'])->keyBy('nom');
        $this->assertSame(130000, $agences['Siège']['recupere']);
        $this->assertSame(20000, $agences['Agence Antsirabe']['recupere']);
        $this->assertSame(3, $agences['Siège']['relances']);
    }

    public function test_portee_du_superviseur_et_filtre_par_agence(): void
    {
        $this->portefeuille();

        $sup = $this->calculer('superviseur', 'Agence Antsirabe');
        $this->assertSame(20000, $sup['total']['recupere']);
        $this->assertSame(['Lova R.'], array_column($sup['parAgent'], 'nom'));

        $siege = $this->calculer('administrateur', null, 'Siège');
        $this->assertSame(['Siège'], array_column($siege['parAgence'], 'nom'));
        $this->assertSame(130000, $siege['total']['recupere']);
    }

    public function test_evolution_du_par_par_import(): void
    {
        ['r1' => $r1, 'r2' => $r2, 'lova' => $lova] = $this->portefeuille();
        $etranger = Dossier::where('organisation', 'imf-autre')->first();

        $ancien = Import::create(['organisation' => 'imf-fanilo', 'nom_fichier' => 'etat-1.csv', 'statut' => Import::VALIDE, 'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery', 'valide_le' => now()->subDays(14)]);
        $recent = Import::create(['organisation' => 'imf-fanilo', 'nom_fichier' => 'etat-2.csv', 'statut' => Import::VALIDE, 'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery', 'valide_le' => now()->subDays(7)]);
        Import::create(['organisation' => 'imf-fanilo', 'nom_fichier' => 'apercu.csv', 'statut' => 'apercu', 'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery']);
        foreach ([[$ancien, $r1, 600000, 20], [$ancien, $r2, 400000, 95], [$recent, $r1, 500000, 40], [$recent, $r2, 300000, 110], [$recent, $lova, 200000, 3], [$recent, $etranger, 900000, 200]] as [$i, $d, $m, $j]) {
            EtatDossier::create(['dossier_id' => $d->id, 'import_id' => $i->id, 'montant_impaye' => $m, 'jours_retard' => $j]);
        }

        $evolution = $this->calculer()['evolutionPar'];
        $this->assertSame(['etat-1.csv', 'etat-2.csv'], array_column($evolution, 'fichier'), 'Imports validés seulement, du plus ancien au plus récent');
        $this->assertSame(40.0, $evolution[0]['par30']);
        $this->assertSame(40.0, $evolution[0]['par90']);
        $this->assertSame(80.0, $evolution[1]['par30'], '(500 000 + 300 000) ÷ 1 000 000, hors autre organisation');
        $this->assertSame(30.0, $evolution[1]['par90']);

        $sup = $this->calculer('superviseur', 'Agence Antsirabe')['evolutionPar'];
        $this->assertSame(0.0, $sup[1]['par30'], 'Agence Antsirabe : seulement le dossier de Lova');
        $this->assertNull($sup[0]['par30'], 'Aucun dossier de l’agence dans le premier import');
    }

    public function test_droits_d_acces_a_la_page(): void
    {
        $this->portefeuille();

        $this->connecte()->get('/rapports')->assertOk()
            ->assertSee('<h1>Rapports</h1>', false)->assertSee('Rado Andria')->assertSee('Montant récupéré par agent')->assertSee('Par agence');
        $this->connecte('lecture', 'Siège', 'sub-lecteur')->get('/rapports')->assertOk()->assertSee('>Rapports</a>', false);
        $this->connecte('superviseur', 'Agence Antsirabe', 'sub-fara')->get('/rapports')->assertOk()
            ->assertSee('agence Agence Antsirabe')->assertSee('Lova R.')->assertDontSee('Rado Andria')->assertDontSee('<h2 style="padding:16px 20px 0">Par agence</h2>', false);
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/rapports')->assertForbidden();
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/rapports/export')->assertForbidden();
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/')->assertDontSee('>Rapports</a>', false);
    }

    public function test_periodes_et_validation(): void
    {
        $this->portefeuille();

        $this->connecte()->get('/rapports?periode=mois_precedent')->assertOk()
            ->assertSee('Période du '.now()->subMonthNoOverflow()->startOfMonth()->format('d/m/Y').' au '.now()->subMonthNoOverflow()->endOfMonth()->format('d/m/Y'))
            ->assertSee("70\u{202F}000\u{00A0}Ar", false);
        $this->connecte()->get('/rapports?du=2026-01-01&au=2025-12-31')->assertSessionHasErrors('au');
        $this->connecte()->get('/rapports?du=pas-une-date')->assertSessionHasErrors('du');
        // Agence hors de la portée : ignorée
        $this->connecte('superviseur', 'Agence Antsirabe', 'sub-fara')->get('/rapports?agence=Siège')->assertOk()->assertDontSee('Rado Andria');
    }

    public function test_export_excel_du_rapport(): void
    {
        $this->portefeuille();

        $reponse = $this->connecte()->get('/rapports/export?periode=mois')->assertOk()->assertHeader('content-type', ClasseurXlsx::TYPE_MIME);
        $this->assertStringContainsString('rapport-recouvrement-imf-fanilo-', $reponse->headers->get('content-disposition'));
        $chemin = $reponse->getFile()->getPathname();

        $this->assertSame(['Synthèse', 'Par agent', 'Par agence', 'Évolution du PAR'], $this->feuilles($chemin));
        $synthese = $this->lireFeuille($chemin, 1);
        $this->assertSame(['Indicateur', 'Valeur'], $synthese[0]);
        $this->assertContains(['Récupéré (total)', '150000'], $synthese);
        $this->assertContains(['Taux de promesses tenues', '50'], $synthese);

        $agents = $this->lireFeuille($chemin, 2);
        $this->assertSame('Agent', $agents[0][0]);
        $this->assertSame(['Rado Andria', '130000'], array_slice($agents[1], 0, 2));
    }

    public function test_export_des_impayes_en_xlsx_dans_la_portee(): void
    {
        $this->portefeuille();
        $this->dossier(['agence' => 'Siège'], ['nom' => '=HYPERLINK("http://piege")']);

        $reponse = $this->connecte('superviseur', 'Siège', 'sub-fara')->get('/impayes/export')->assertOk()->assertHeader('content-type', ClasseurXlsx::TYPE_MIME);
        $this->assertStringEndsWith('.xlsx', $reponse->headers->get('content-disposition'));
        $lignes = $this->lireFeuille($reponse->getFile()->getPathname(), 1);

        $this->assertSame('N° de prêt', $lignes[0][0]);
        $this->assertCount(5, $lignes, 'En-tête + 4 dossiers en cours du Siège (ni Antsirabe, ni autre organisation, ni régularisé)');
        $noms = array_column($lignes, 2);
        $this->assertContains('=HYPERLINK("http://piege")', $noms, 'Gardé comme texte');
        $this->assertNotContains('Client autre IMF', $noms);

        // Montant et date enregistrés comme nombres (date = numéro de série Excel)
        $xml = $this->xmlFeuille($reponse->getFile()->getPathname(), 1);
        $this->assertStringContainsString('<c r="K2" s="2"><v>', $xml);
        $this->assertMatchesRegularExpression('/<c r="L2" s="4"><v>\d{5}<\/v><\/c>/', $xml);
        $this->assertStringNotContainsString('<f>', $xml, 'Aucune formule');
    }

    public function test_classeur_lisible_par_le_lecteur_d_import(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'test');
        (new ClasseurXlsx)->feuille('Une feuille : [test] très longue pour Excel vraiment', ['A', 'B', 'C'], [
            ['Texte & <balise>', 1250000, ['valeur' => CarbonImmutable::create(2026, 12, 3), 'format' => 'date']],
            [null, 12.5, 'Fin'],
        ], ['texte', 'montant', 'date'])->enregistrer($chemin);

        $lignes = app(\App\Services\Import\LecteurTableur::class)->lire($chemin, 'xlsx');
        $this->assertSame([['A', 'B', 'C'], ['Texte & <balise>', '1250000', '46359'], ['', '12.5', 'Fin']], $lignes);
        $this->assertSame(['Une feuille    test  très longu'], $this->feuilles($chemin), '31 caractères, sans [ ] :');
        $this->assertSame('AA', ClasseurXlsx::colonne(26));
        @unlink($chemin);
    }

    /** @return list<string> */
    private function feuilles(string $chemin): array
    {
        $zip = new ZipArchive;
        $zip->open($chemin);
        $classeur = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $zip->close();

        return array_map(fn ($s) => (string) $s['name'], iterator_to_array($classeur->sheets->sheet, false));
    }

    private function xmlFeuille(string $chemin, int $numero): string
    {
        $zip = new ZipArchive;
        $zip->open($chemin);
        $xml = $zip->getFromName("xl/worksheets/sheet{$numero}.xml");
        $zip->close();

        return $xml;
    }

    /** @return list<list<string>> */
    private function lireFeuille(string $chemin, int $numero): array
    {
        $lignes = [];
        foreach (simplexml_load_string($this->xmlFeuille($chemin, $numero))->sheetData->row as $row) {
            $ligne = [];
            foreach ($row->c as $c) {
                $ligne[] = (string) $c['t'] === 'inlineStr' ? (string) $c->is->t : (string) $c->v;
            }
            $lignes[] = $ligne;
        }

        return $lignes;
    }
}
