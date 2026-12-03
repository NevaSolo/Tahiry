<?php

namespace Tests\Feature;

use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Echeance;
use App\Models\Import;
use App\Models\Modification;
use App\Models\Paiement;
use App\Services\ServiceEcheancier;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Prêts gérés avec un échéancier : mensualités, retards, pénalités, paiements (décisions du 03/12/2026). */
class EcheancierTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** Prêt de 1 200 000 Ar sur 12 mois à 24 % par an, débloqué le 01/09/2026, 1re échéance le 01/10/2026. */
    private function creerPret(array $surcharge = [], string $role = 'administrateur', string $identifiant = 'sub-hery')
    {
        return $this->connecte($role, 'Siège', $identifiant)->post('/prets', $surcharge + [
            'nom' => 'Rasoanirina Lalao', 'telephone' => '034 12 345 67', 'agence' => 'Siège', 'produit' => 'Crédit commerce',
            'montant_prete' => '1 200 000', 'date_deblocage' => '2026-09-01', 'date_premiere_echeance' => '2026-10-01',
            'duree_mois' => 12, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '3',
        ]);
    }

    private function payer(Dossier $dossier, int $montant, string $date = '2026-12-03')
    {
        return $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => (string) $montant, 'date_paiement' => $date, 'moyen' => 'mvola']);
    }

    public function test_calcul_degressif(): void
    {
        $lignes = ServiceEcheancier::calculer(1200000, 12, 24, 'degressif', CarbonImmutable::parse('2026-01-31'));

        $this->assertCount(12, $lignes);
        $this->assertSame(113472, $lignes[0]['montant'], 'Mensualité constante : 1 200 000 × 2 % ÷ (1 − 1,02^−12)');
        $this->assertSame(24000, $lignes[0]['interet'], 'Intérêts du 1er mois : 2 % du capital');
        $this->assertSame(89472, $lignes[0]['capital']);
        $this->assertSame(1200000, array_sum(array_column($lignes, 'capital')));
        $this->assertSame(0, $lignes[11]['capital_restant']);
        $this->assertEqualsWithDelta(113472, $lignes[11]['montant'], 5, 'Dernière échéance : écart d’arrondi seulement');
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_column(array_slice($lignes, 0, 3), 'date_echeance'), 'Fin de mois conservée');
    }

    public function test_calcul_lineaire_et_taux_nul(): void
    {
        $lignes = ServiceEcheancier::calculer(1200000, 12, 24, 'lineaire', CarbonImmutable::parse('2026-10-01'));
        $this->assertSame([100000, 24000, 124000], [$lignes[0]['capital'], $lignes[0]['interet'], $lignes[0]['montant']]);
        $this->assertSame(288000, array_sum(array_column($lignes, 'interet')), '24 % par an sur 12 mois, sur le capital de départ');

        $sansInteret = ServiceEcheancier::calculer(1000000, 3, 0, 'degressif', CarbonImmutable::parse('2026-10-01'));
        $this->assertSame([333333, 333333, 333334], array_column($sansInteret, 'montant'));
    }

    public function test_creation_d_un_pret_avec_echeancier(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-15'));
        $this->creerPret()->assertRedirect()->assertSessionHas('succes', 'Prêt enregistré : 12 mensualités de '.\App\Support\Format::ariary(124000).'.');

        $dossier = Dossier::firstOrFail();
        $this->assertTrue($dossier->avec_echeancier);
        $this->assertSame(Dossier::A_JOUR, $dossier->statut, 'Aucune échéance passée');
        $this->assertNull($dossier->date_premier_impaye);
        $this->assertSame('PR-2026-00001', $dossier->numero_pret);
        $this->assertSame('M-000001', $dossier->debiteur->numero_client);
        $this->assertSame(12, Echeance::count());
        $this->assertSame(1200000, (int) $dossier->capital_restant_du);
        $this->assertSame(0, Modification::count(), 'Pas de changement de statut journalisé à la création');

        // À jour : hors de la liste des impayés en cours, visible avec le filtre et dans les clients
        $this->connecte()->get('/impayes')->assertDontSee('Rasoanirina Lalao');
        $this->connecte()->get('/impayes?statut=a_jour')->assertSee('Rasoanirina Lalao');
        $this->connecte()->get('/clients')->assertSee('Rasoanirina Lalao')->assertSee('1 à jour');
        $this->connecte()->get("/dossiers/{$dossier->id}?onglet=echeancier")->assertOk()
            ->assertSee('Prêt avec échéancier')->assertSee('À venir')->assertSee("124\u{202F}000\u{00A0}Ar", false)->assertSee('0 sur 12');
    }

    public function test_retards_et_penalites(): void
    {
        $this->creerPret()->assertRedirect();
        $dossier = Dossier::firstOrFail();

        // 3 échéances passées (01/10, 01/11, 01/12), pénalité 3 % par mois = 0,1 % par jour de ce qui reste dû
        $this->assertSame(Dossier::EN_COURS, $dossier->statut);
        $this->assertSame('2026-10-01', $dossier->date_premier_impaye->toDateString());
        $this->assertSame([300000, 72000], [(int) $dossier->impaye_capital, (int) $dossier->impaye_interets]);
        $this->assertSame(7812 + 3968 + 248, (int) $dossier->impaye_penalites, '124 000 × 0,1 % × 63, 32 et 2 jours');
        $this->assertSame(384028, (int) $dossier->montant_impaye);
        $this->connecte()->get('/impayes')->assertSee('Rasoanirina Lalao');
    }

    public function test_paiement_impute_sur_les_echeances_puis_annulation(): void
    {
        $this->creerPret()->assertRedirect();
        $dossier = Dossier::firstOrFail();

        // Payé le 15/11 : échéance 1 (pénalité de 45 jours 5 580 + 124 000), puis 420 sur la pénalité de l'échéance 2
        $this->payer($dossier, 130000, '2026-11-15')->assertSessionHas('succes');
        $dossier->refresh();
        $e = Echeance::orderBy('numero')->get();
        $this->assertSame('2026-11-15', $e[0]->soldee_le->toDateString());
        $this->assertSame(5580, (int) $e[0]->penalite);
        $this->assertSame([3968, 420], [(int) $e[1]->penalite, (int) $e[1]->paye_penalite]);
        $this->assertSame([200000, 48000, 3548 + 248], [(int) $dossier->impaye_capital, (int) $dossier->impaye_interets, (int) $dossier->impaye_penalites]);
        $this->assertSame('2026-11-01', $dossier->date_premier_impaye->toDateString());

        // Annulation : tout est recalculé comme sans ce paiement
        $paiement = Paiement::firstOrFail();
        $this->connecte()->post("/paiements/{$paiement->id}/annuler", ['motif' => 'Saisi deux fois'])->assertSessionHas('succes');
        $this->assertSame(384028, (int) $dossier->refresh()->montant_impaye);
        $this->assertNull(Echeance::where('numero', 1)->first()->soldee_le);
    }

    public function test_rattrapage_par_avance_et_solde(): void
    {
        $this->creerPret()->assertRedirect();
        $dossier = Dossier::firstOrFail();

        // Tout le retard payé aujourd'hui : à jour (prochaine échéance le 01/01/2027)
        $this->payer($dossier, 384028)->assertSessionHas('succes');
        $this->assertSame(Dossier::A_JOUR, $dossier->refresh()->statut);
        $this->assertSame(0, (int) $dossier->montant_impaye);
        $this->assertDatabaseHas('modifications', ['dossier_id' => $dossier->id, 'champ' => 'statut', 'nouvelle_valeur' => 'À jour (échéances en retard payées)']);

        // Par avance : intérêts puis capital de l'échéance suivante
        $this->payer($dossier, 50000)->assertSessionHas('succes');
        $e4 = Echeance::where('numero', 4)->first();
        $this->assertSame([24000, 26000], [(int) $e4->paye_interet, (int) $e4->paye_capital]);
        $this->assertSame('Payée en partie', $e4->etat()[0]);

        // Plus que le reste à payer : refusé ; le reste exact : prêt soldé
        $reste = ServiceEcheancier::resteAPayer($dossier);
        $this->assertSame(9 * 124000 - 50000, $reste);
        $this->payer($dossier, $reste + 1)->assertSessionHasErrors('montant');
        $this->payer($dossier, $reste)->assertSessionHas('succes');
        $dossier->refresh();
        $this->assertSame(Dossier::REGULARISE, $dossier->statut);
        $this->assertSame('Soldé', $dossier->libelleStatut());
        $this->assertSame(0, (int) $dossier->capital_restant_du);
        $this->payer($dossier, 1000)->assertStatus(422);
        $this->connecte()->post("/dossiers/{$dossier->id}/regulariser")->assertStatus(422);
    }

    public function test_une_echeance_passee_fait_entrer_le_pret_en_impaye_le_lendemain(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-15'));
        $this->creerPret()->assertRedirect();
        $dossier = Dossier::firstOrFail();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 08:00'));
        $this->artisan('recouvrement:echeanciers')->assertSuccessful();
        $this->assertSame(Dossier::A_JOUR, $dossier->refresh()->statut, 'Le jour de l’échéance, pas encore en retard');

        $this->travelTo(CarbonImmutable::parse('2026-10-02 08:00'));
        $this->artisan('recouvrement:echeanciers')->assertSuccessful();
        $dossier->refresh();
        $this->assertSame(Dossier::EN_COURS, $dossier->statut);
        $this->assertSame(124000 + 124, (int) $dossier->montant_impaye, 'Un jour de pénalité');
        $this->assertSame(1, $dossier->joursRetard());
    }

    public function test_conditions_modifiables_tant_qu_aucun_paiement(): void
    {
        $this->creerPret()->assertRedirect();
        $dossier = Dossier::firstOrFail();
        $champs = ['nom' => 'Rasoanirina Lalao', 'agence' => 'Siège', 'montant_prete' => '600 000', 'date_deblocage' => '2026-09-01',
            'date_premiere_echeance' => '2026-10-01', 'duree_mois' => 6, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '3'];

        $this->connecte()->put("/prets/{$dossier->id}", $champs)->assertRedirect();
        $this->assertSame(6, Echeance::count());
        $this->assertSame(112000, (int) $dossier->refresh()->mensualite, '100 000 + 12 000');
        $this->assertDatabaseHas('modifications', ['dossier_id' => $dossier->id, 'champ' => 'duree_mois', 'ancienne_valeur' => '12 mois', 'nouvelle_valeur' => '6 mois']);

        // Après un paiement : les conditions ne changent plus (seuls client, agence et produit)
        $this->payer($dossier, 10000);
        $this->connecte()->put("/prets/{$dossier->id}", ['duree_mois' => 24, 'nom' => 'Lalao R.'] + $champs)->assertRedirect();
        $this->assertSame(6, Echeance::count());
        $this->assertSame('Lalao R.', $dossier->debiteur->refresh()->nom);
        $this->connecte()->get("/prets/{$dossier->id}/modifier")->assertSee('les conditions du prêt ne peuvent plus changer');

        // Un dossier d'impayé classique n'a pas de formulaire de prêt
        $classique = $this->dossier();
        $this->connecte()->get("/prets/{$classique->id}/modifier")->assertForbidden();
    }

    public function test_droits_et_validation(): void
    {
        $this->creerPret([], 'lecture', 'sub-lecteur')->assertForbidden();
        $this->creerPret(['taux_annuel' => 'beaucoup', 'date_premiere_echeance' => '2026-08-01', 'duree_mois' => 0])
            ->assertSessionHasErrors(['taux_annuel', 'date_premiere_echeance', 'duree_mois']);
        $this->assertSame(0, Dossier::count());

        // Agent : le prêt lui est affecté ; taux avec virgule accepté
        $this->creerPret(['taux_annuel' => '24,5'], 'agent', 'sub-rado')->assertRedirect();
        $dossier = Dossier::firstOrFail();
        $this->assertSame('sub-rado', $dossier->agent_identifiant);
        $this->assertSame(24.5, $dossier->taux_annuel);

        // Aperçu pendant la saisie
        $this->connecte()->postJson('/prets/apercu', ['montant_prete' => '1 200 000', 'duree_mois' => 12, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'date_premiere_echeance' => '2026-10-01'])
            ->assertOk()->assertJsonPath('lignes.0.montant', 124000)->assertJsonPath('interets', 288000)->assertJsonPath('lignes.11.date', '01/09/2027');
    }

    public function test_nouveau_pret_depuis_la_fiche_client(): void
    {
        $client = Debiteur::create(['organisation' => 'imf-fanilo', 'numero_client' => 'C-77', 'nom' => 'Rakoto Jean']);
        $this->dossier(['debiteur_id' => $client->id]);

        $this->connecte()->get("/clients/{$client->id}")->assertSee('Nouveau prêt pour ce client');
        $this->connecte()->get("/prets/nouveau?client={$client->id}")->assertOk()->assertSee('C-77')->assertSee('value="Rakoto Jean"', false);
        $this->creerPret(['numero_client' => 'C-77', 'nom' => 'Rakoto Jean'])->assertRedirect();
        $this->assertSame(2, $client->dossiers()->count());
    }

    public function test_l_import_ne_reprend_pas_un_pret_avec_echeancier(): void
    {
        $this->creerPret(['numero_pret' => 'P-GERE'])->assertRedirect();
        $chemin = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($chemin, "N° de prêt;N° client;Nom du client;Agence;Total impayé;Date du premier impayé\nP-GERE;C-1;Lalao;Siège;5000;01/11/2026\nP-AUTRE;C-2;Jean;Siège;8000;01/11/2026");

        $this->connecte()->post('/imports', ['fichier' => new UploadedFile($chemin, 'impayes.csv', 'text/csv', null, true)])->assertRedirect();
        $import = Import::latest('id')->firstOrFail();
        $this->assertStringContainsString('géré avec un échéancier', collect($import->erreurs)->firstWhere('numero_pret', 'P-GERE')['message']);
        $this->assertSame(['P-AUTRE'], array_column($import->lignesAnalysees(), 'numero_pret'));
    }
}
