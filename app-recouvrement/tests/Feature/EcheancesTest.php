<?php

namespace Tests\Feature;

use App\Models\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Échéances à encaisser aujourd'hui, à rappeler avant la date, en retard : écran, « Ma file », tableau de bord. */
class EcheancesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
    }

    /** Prêt de 600 000 Ar sur 6 mois (linéaire, 24 %) : mensualité 112 000 Ar. */
    private function pret(string $nom, string $premiere, string $identifiant = 'sub-rado'): Dossier
    {
        $this->connecte('agent', 'Siège', $identifiant)->post('/prets', [
            'nom' => $nom, 'telephone' => '034 11 222 33', 'agence' => 'Siège', 'montant_prete' => '600000',
            'date_deblocage' => CarbonImmutable::parse($premiere)->subMonth()->toDateString(), 'date_premiere_echeance' => $premiere,
            'duree_mois' => 6, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '2',
        ])->assertRedirect();

        return Dossier::latest('id')->firstOrFail();
    }

    private function portefeuille(): array
    {
        return [
            'jour' => $this->pret('Rakoto Jour', '2026-12-03'),
            'bientot' => $this->pret('Rabe Bientôt', '2026-12-05'),
            'lova' => $this->pret('Rasoa Lova', '2026-12-08', 'sub-lova'),
            'retard' => $this->pret('Randria Retard', '2026-11-20'),
        ];
    }

    public function test_ecran_echeances_par_periode_et_portee(): void
    {
        $this->portefeuille();

        $rado = fn (string $url) => $this->connecte('agent', 'Siège', 'sub-rado')->get($url)->assertOk();
        $rado('/echeances')->assertSee('Rakoto Jour')->assertSee('Aujourd’hui')->assertDontSee('Rabe Bientôt')->assertDontSee('Randria Retard');
        $rado('/echeances?onglet=semaine')->assertSee('Rabe Bientôt')->assertSee('Dans 2 jours')->assertDontSee('Rasoa Lova', false);
        $rado('/echeances?onglet=retard')->assertSee('Randria Retard')->assertSee('Retard de 13 j');
        $rado('/')->assertSee('Échéances <span class="compte-onglet">1</span>', false);

        // Administrateur : toute l'organisation, filtre par agent
        $this->connecte()->get('/echeances?onglet=semaine')->assertSee('Rasoa Lova')->assertSee('Rabe Bientôt');
        $this->connecte()->get('/echeances?onglet=semaine&agent=sub-lova')->assertSee('Rasoa Lova')->assertDontSee('Rabe Bientôt');
    }

    public function test_une_echeance_payee_sort_de_la_liste(): void
    {
        ['jour' => $jour] = $this->portefeuille();

        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$jour->id}/paiements", ['montant' => '112000', 'date_paiement' => '2026-12-03', 'moyen' => 'especes'])
            ->assertSessionHas('succes');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/echeances')->assertDontSee('Rakoto Jour')->assertSee('Aucune échéance à encaisser aujourd’hui.');
    }

    public function test_ma_file_et_tableau_de_bord(): void
    {
        $this->portefeuille();

        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertOk()
            ->assertSee('Échéances à encaisser ou à rappeler')
            ->assertSee('Rakoto Jour')->assertSee('À encaisser aujourd’hui')
            ->assertSee('Rabe Bientôt')->assertSee('Dans 2 jours : prévenir le client')
            ->assertDontSee('Rasoa Lova') // prêt d'un autre agent
            ->assertSee('2 échéances dans les 4 jours');

        $this->connecte()->get('/')->assertSee('Échéances à encaisser aujourd’hui')->assertSee('Échéances des 7 prochains jours : prévenir les clients');
    }

    public function test_rien_pour_une_organisation_sans_pret_avec_echeancier(): void
    {
        $this->dossier();
        Cache::flush();

        $this->connecte()->get('/')->assertDontSee('>Échéances', false)->assertDontSee('Échéances à encaisser aujourd’hui');
        $this->connecte()->get('/echeances')->assertOk()->assertSee('Aucun prêt avec échéancier pour l’instant.');
    }
}
