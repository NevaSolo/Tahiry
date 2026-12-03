<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\Import;
use App\Models\Paiement;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

/** Import de l'état des impayés : aperçu sans effet, validation, réimport (cahier des charges, section 4.1). */
class ImportTest extends TestCase
{
    private const ENTETE = 'N° de prêt;N° client;Nom du client;Agence;Capital impayé;Intérêts impayés;Pénalités;Total impayé;Date du premier impayé;Téléphone;Agent';

    private function csv(array $lignes, string $entete = self::ENTETE, string $nom = 'impayes.csv'): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($chemin, implode("\n", array_merge([$entete], $lignes)));

        return new UploadedFile($chemin, $nom, 'text/csv', null, true);
    }

    private function envoyer(UploadedFile $fichier): Import
    {
        $this->connecte()->post('/imports', ['fichier' => $fichier])->assertRedirect();

        return Import::latest('id')->firstOrFail();
    }

    public function test_l_apercu_ne_modifie_rien_puis_la_validation_cree_les_dossiers(): void
    {
        $import = $this->envoyer($this->csv([
            'PR-001;CL-01;RAKOTO Jean;Siège;450 000;62 000;15 000;527 000;15/09/2026;034 12 345 67;',
            'PR-002;CL-02;RASOA Marie;agence antsirabe;;;;180000;2026-11-02;;',
        ]));

        $this->assertSame(Import::APERCU, $import->statut);
        $this->assertSame(0, Dossier::count(), 'l\'aperçu ne crée aucun dossier');
        $this->assertSame(2, $import->resume['nouveaux']);
        $this->assertSame(707000, $import->resume['montant_total']);

        $this->connecte()->get("/imports/{$import->id}")->assertOk()
            ->assertSee('Aperçu de l')
            ->assertSee('RAKOTO Jean')
            ->assertSee('Valider l');

        $this->connecte()->post("/imports/{$import->id}/valider")->assertRedirect("/imports/{$import->id}");

        $this->assertSame(Import::VALIDE, $import->fresh()->statut);
        $this->assertNull($import->fresh()->lignes, 'les lignes analysées ne sont plus conservées');
        $d1 = Dossier::where('numero_pret', 'PR-001')->first();
        $this->assertSame(527000, $d1->montant_impaye);
        $this->assertSame(450000, $d1->impaye_capital);
        $this->assertSame('2026-09-15', $d1->date_premier_impaye->toDateString());
        $this->assertSame('034 12 345 67', $d1->debiteur->telephone);
        $this->assertSame('imf-fanilo', $d1->organisation);
        $this->assertSame(Dossier::ORIGINE_IMPORT, $d1->origine);
        // Agence reconnue sans tenir compte de la casse, enregistrée sous son nom officiel
        $this->assertSame('Agence Antsirabe', Dossier::where('numero_pret', 'PR-002')->value('agence'));
        $this->assertSame(2, $d1->etats()->count() + Dossier::where('numero_pret', 'PR-002')->first()->etats()->count());

        // Une seconde validation est sans effet
        $this->connecte()->post("/imports/{$import->id}/valider")->assertSessionHas('erreur');
        $this->assertSame(2, Dossier::count());
    }

    public function test_noms_de_colonnes_varies_et_separateur_virgule(): void
    {
        $import = $this->envoyer($this->csv([
            '"PR 77","C-9","Ravao Hanta","Siège","1.250.000","30"',
        ], 'Num prêt,Code client,Client,Agence,Montant impayé,Jours de retard'));

        $this->assertSame(0, $import->lignes_erreur, json_encode($import->erreurs));
        $ligne = $import->lignesAnalysees()[0];
        $this->assertSame(1250000, $ligne['montant_impaye']);
        $this->assertSame(now()->subDays(30)->toDateString(), $ligne['date_premier_impaye']);
    }

    public function test_les_lignes_en_erreur_sont_signalees_et_ignorees(): void
    {
        $import = $this->envoyer($this->csv([
            'PR-001;CL-01;RAKOTO Jean;Siège;;;;100000;01/10/2026;;',
            'PR-001;CL-02;Doublon;Siège;;;;100000;01/10/2026;;',
            'PR-003;CL-03;Agence fausse;Tamatave;;;;100000;01/10/2026;;',
            'PR-004;CL-04;Montant faux;Siège;;;;beaucoup;01/10/2026;;',
            'PR-005;CL-05;Sans date;Siège;;;;100000;;;',
            'PR-006;CL-06;Date future;Siège;;;;100000;01/01/2099;;',
            ';CL-07;Sans numéro;Siège;;;;100000;01/10/2026;;',
        ]));

        $this->assertSame(7, $import->lignes_total);
        $this->assertSame(6, $import->lignes_erreur);
        $messages = collect($import->erreurs)->pluck('message')->join(' | ');
        $this->assertStringContainsString('Numéro de prêt en double (déjà à la ligne 2)', $messages);
        $this->assertStringContainsString('Agence inconnue : « Tamatave »', $messages);
        $this->assertStringContainsString('Total impayé illisible', $messages);
        $this->assertStringContainsString('Date du premier impayé manquante', $messages);
        $this->assertStringContainsString('dans le futur', $messages);
        $this->assertStringContainsString('N° de prêt manquant', $messages);

        // Rapport téléchargeable
        $rapport = $this->connecte()->get("/imports/{$import->id}/erreurs.csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('Ligne;"N° de prêt";Niveau;Message', $rapport);
        $this->assertStringContainsString('Tamatave', $rapport);

        $this->connecte()->post("/imports/{$import->id}/valider");
        $this->assertSame(['PR-001'], Dossier::pluck('numero_pret')->all(), 'seule la ligne valide est importée');
    }

    public function test_colonnes_obligatoires_absentes(): void
    {
        $this->connecte()->post('/imports', ['fichier' => $this->csv(['PR-1;Jean;1000'], 'N° de prêt;Nom;Total impayé')])
            ->assertSessionHasErrors(['fichier' => 'Colonnes obligatoires introuvables : N° client, Agence, Date du premier impayé. Téléchargez le modèle pour voir les noms reconnus.']);

        $this->connecte()->post('/imports', ['fichier' => $this->csv(['a;b'], 'Colonne A;Colonne B')])
            ->assertSessionHasErrors('fichier');
        $this->assertSame(0, Import::count());
    }

    public function test_le_reimport_constate_les_paiements_regularise_les_absents_et_reprend_les_dossiers_manuels(): void
    {
        $baisse = $this->dossier(['numero_pret' => 'PR-A', 'montant_impaye' => 500000]);
        $absent = $this->dossier(['numero_pret' => 'PR-B']);
        $manuelAbsent = $this->dossier(['numero_pret' => 'PR-C', 'origine' => Dossier::ORIGINE_MANUELLE]);
        $manuelRepris = $this->dossier(['numero_pret' => 'PR-D', 'origine' => Dossier::ORIGINE_MANUELLE]);
        $regularise = $this->dossier(['numero_pret' => 'PR-E', 'statut' => Dossier::REGULARISE]);

        $import = $this->envoyer($this->csv([
            "PR-A;{$baisse->debiteur->numero_client};{$baisse->debiteur->nom};Siège;;;;300000;01/10/2026;;",
            "PR-D;{$manuelRepris->debiteur->numero_client};{$manuelRepris->debiteur->nom};Siège;;;;650000;01/10/2026;;",
            "PR-E;{$regularise->debiteur->numero_client};{$regularise->debiteur->nom};Siège;;;;90000;01/11/2026;;",
        ]));

        $r = $import->resume;
        $this->assertSame([0, 3, 1, 1, 1, 200000, 1], [$r['nouveaux'], $r['mis_a_jour'], $r['rouverts'], $r['repris'], $r['paiements_constates'], $r['montant_constate'], $r['regularises']]);

        $this->connecte()->post("/imports/{$import->id}/valider");

        $paiement = Paiement::where('dossier_id', $baisse->id)->sole();
        $this->assertSame([200000, 'import'], [$paiement->montant, $paiement->source]);
        $this->assertSame(300000, $baisse->fresh()->montant_impaye);

        $this->assertSame(Dossier::REGULARISE, $absent->fresh()->statut);
        $this->assertSame(Dossier::EN_COURS, $manuelAbsent->fresh()->statut, 'un dossier manuel absent du fichier n\'est pas touché');
        $this->assertSame([Dossier::ORIGINE_IMPORT, 650000], [$manuelRepris->fresh()->origine, $manuelRepris->fresh()->montant_impaye]);
        $this->assertTrue($manuelRepris->modifications()->where('champ', 'origine')->exists(), 'la reprise est tracée');
        $this->assertSame(Dossier::EN_COURS, $regularise->fresh()->statut, 'un prêt revenu en impayé est rouvert');
    }

    public function test_fichier_excel(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Impayés" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>N° de prêt</t></si><si><t>N° client</t></si><si><t>Nom</t></si><si><t>Agence</t></si><si><t>Total impayé</t></si><si><t>Date du premier impayé</t></si><si><t>RANDRIA Paul</t></si><si><t>Siège</t></si></sst>');
        // Montant numérique avec imprécision Excel, date en numéro de série (46280 = 15/09/2026), cellule vide sautée (pas de D2 → colonne E)
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c><c r="F1" t="s"><v>5</v></c></row>'
            .'<row r="2"><c r="A2" t="inlineStr"><is><t>PR-X1</t></is></c><c r="B2"><v>1042</v></c><c r="C2" t="s"><v>6</v></c><c r="D2" t="s"><v>7</v></c><c r="E2"><v>734999.99999999988</v></c><c r="F2"><v>46280</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $import = $this->envoyer(new UploadedFile($chemin, 'etat.xlsx', null, null, true));

        $this->assertSame(0, $import->lignes_erreur, json_encode($import->erreurs));
        $ligne = $import->lignesAnalysees()[0];
        $this->assertSame(['PR-X1', '1042', 'RANDRIA Paul', 'Siège', 735000, '2026-09-15'],
            [$ligne['numero_pret'], $ligne['numero_client'], $ligne['nom'], $ligne['agence'], $ligne['montant_impaye'], $ligne['date_premier_impaye']]);
    }

    public function test_agent_reconnu_par_son_nom_ou_attendu_par_son_e_mail(): void
    {
        Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => 'sub-rado', 'nom' => 'Rado Andriana', 'email' => 'rado@exemple.mg', 'role' => 'agent']);

        $import = $this->envoyer($this->csv([
            'PR-1;CL-1;Jean;Siège;;;;1000;01/10/2026;;rado andriana',
            'PR-2;CL-2;Paul;Siège;;;;1000;01/10/2026;;fara@exemple.mg',
            'PR-3;CL-3;Marc;Siège;;;;1000;01/10/2026;;Inconnu',
        ]));
        $this->assertCount(2, $import->avertissements());
        $this->connecte()->post("/imports/{$import->id}/valider");

        $this->assertSame('sub-rado', Dossier::where('numero_pret', 'PR-1')->value('agent_identifiant'));
        $this->assertSame('en-attente:fara@exemple.mg', Dossier::where('numero_pret', 'PR-2')->value('agent_identifiant'));
        $this->assertNull(Dossier::where('numero_pret', 'PR-3')->value('agent_identifiant'));

        // Première connexion de Fara (superviseure) : ses dossiers lui reviennent
        $this->connecte('superviseur', 'Siège', 'sub-fara', 'Fara Rasoa', 'fara@exemple.mg')->get('/')->assertOk();
        $this->assertSame(['sub-fara', 'Fara Rasoa'], array_values(Dossier::where('numero_pret', 'PR-2')->first(['agent_identifiant', 'agent_nom'])->toArray()));
        $this->assertSame(0, Agent::where('identifiant', 'like', 'en-attente:%')->count());
    }

    public function test_abandon_d_un_apercu(): void
    {
        $import = $this->envoyer($this->csv(['PR-1;CL-1;Jean;Siège;;;;1000;01/10/2026;;']));

        $this->connecte()->post("/imports/{$import->id}/annuler")->assertRedirect('/imports');

        $this->assertSame(Import::ANNULE, $import->fresh()->statut);
        $this->connecte()->post("/imports/{$import->id}/valider")->assertSessionHas('erreur');
        $this->assertSame(0, Dossier::count());
    }

    public function test_l_import_est_reserve_aux_administrateurs_de_l_organisation(): void
    {
        foreach (['superviseur', 'agent', 'lecture'] as $role) {
            $this->connecte($role)->get('/imports')->assertForbidden();
            $this->connecte($role)->post('/imports', ['fichier' => $this->csv([])])->assertForbidden();
        }

        $autre = Import::create(['organisation' => 'autre-imf', 'nom_fichier' => 'x.csv', 'auteur_identifiant' => 'x', 'auteur_nom' => 'X']);
        $this->connecte()->get("/imports/{$autre->id}")->assertNotFound();
        $this->connecte()->post("/imports/{$autre->id}/valider")->assertNotFound();
    }

    public function test_page_imports_et_modele(): void
    {
        $this->connecte()->get('/imports')->assertOk()->assertSee("Importer l'état des impayés", false)->assertSee('Num prêt');

        $modele = $this->connecte()->get('/imports/modele.csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"N° de prêt\";\"N° client\"", $modele);

        // Le modèle se réimporte tel quel
        $chemin = tempnam(sys_get_temp_dir(), 'mod');
        file_put_contents($chemin, $modele);
        $import = $this->envoyer(new UploadedFile($chemin, 'modele.csv', 'text/csv', null, true));
        $this->assertSame([2, 0], [$import->lignes_total, $import->lignes_erreur], json_encode($import->erreurs));
    }
}
