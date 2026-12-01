<?php

namespace Tests\Feature;

use App\Models\DemandeDemo;
use App\Models\JournalAudit;
use App\Models\Outil;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class LanceurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function utilisateur(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    /** @return array<string, string> code => état */
    private function etats(array $outils): array
    {
        return collect($outils)->pluck('etat', 'code')->all();
    }

    public function test_hery_voit_ses_outils_souscrits_et_les_autres_grises(): void
    {
        $this->actingAs($this->utilisateur('hery@exemple.mg'))
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Lanceur')
                ->has('outils', 7)
                ->where('outils', function ($outils) {
                    $etats = $this->etats($outils->all());

                    return $etats['recouvrement'] === 'actif'
                        && $etats['credit'] === 'actif'
                        && $etats['rapprochement'] === 'actif'
                        && $etats['kyc'] === 'non_souscrit'
                        && $etats['paie'] === 'non_souscrit';
                })
                ->where('abonnement.offre', 'Pack Institution')
                ->where('abonnement.joursRestants', 23)
            );
    }

    public function test_seul_un_outil_disponible_est_ouvrable(): void
    {
        $this->actingAs($this->utilisateur('hery@exemple.mg'))
            ->get('/')
            ->assertInertia(fn (Page $page) => $page->where('outils', function ($outils) {
                $ouvrables = collect($outils->all())->where('ouvrable', true)->pluck('code')->all();

                // Crédit et Rapprochement sont souscrits mais « bientôt disponibles »
                return $ouvrables === ['recouvrement'];
            }));
    }

    public function test_rado_n_a_pas_acces_aux_outils_non_attribues_ni_au_detail_de_l_abonnement(): void
    {
        $this->actingAs($this->utilisateur('rado@exemple.mg'))
            ->get('/')
            ->assertInertia(fn (Page $page) => $page
                ->where('outils', function ($outils) {
                    $etats = $this->etats($outils->all());

                    return $etats['recouvrement'] === 'actif' && $etats['credit'] === 'sans_acces';
                })
                ->where('abonnement', null)
            );
    }

    public function test_ouvrir_un_outil_autorise_journalise_et_redirige_vers_l_outil(): void
    {
        $hery = $this->utilisateur('hery@exemple.mg');

        $this->actingAs($hery)->get('/outils/recouvrement/ouvrir')->assertRedirect('http://localhost:8101');

        $this->assertTrue(JournalAudit::where('action', 'ouverture_outil')
            ->where('utilisateur_id', $hery->id)
            ->where('entite_id', Outil::where('code', 'recouvrement')->value('id'))
            ->exists());
    }

    public function test_ouvrir_un_outil_non_autorise_est_refuse(): void
    {
        $this->actingAs($this->utilisateur('rado@exemple.mg'))
            ->get('/outils/credit/ouvrir')
            ->assertRedirect('/')
            ->assertSessionHas('erreur');

        $this->actingAs($this->utilisateur('hery@exemple.mg'))
            ->get('/outils/kyc/ouvrir')
            ->assertRedirect('/');
    }

    public function test_un_abonnement_expire_au_dela_du_delai_de_grace_ferme_les_outils(): void
    {
        $hery = $this->utilisateur('hery@exemple.mg');
        $hery->organisation->abonnements()->update(['fin_le' => now()->subDays(8)->toDateString()]);

        $this->actingAs($hery)->get('/outils/recouvrement/ouvrir')->assertRedirect('/');
    }

    public function test_pendant_le_delai_de_grace_les_outils_restent_ouverts(): void
    {
        $hery = $this->utilisateur('hery@exemple.mg');
        $hery->organisation->abonnements()->update(['fin_le' => now()->subDays(3)->toDateString()]);

        $this->actingAs($hery)->get('/outils/recouvrement/ouvrir')->assertRedirect('http://localhost:8101');
    }

    public function test_demander_une_demo_enregistre_une_seule_demande_ouverte(): void
    {
        $hery = $this->utilisateur('hery@exemple.mg');

        $this->actingAs($hery)->from('/')
            ->post('/outils/kyc/demande-demo', ['message' => '12 agents concernés'])
            ->assertRedirect('/')
            ->assertSessionHas('succes');

        $this->actingAs($hery)->from('/')->post('/outils/kyc/demande-demo');

        $this->assertSame(1, DemandeDemo::count());
        $this->assertSame('12 agents concernés', DemandeDemo::first()->message);
    }
}
