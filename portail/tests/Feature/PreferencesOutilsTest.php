<?php

namespace Tests\Feature;

use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\OutilsUtilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Favoris et ordre personnel des outils (F-13). */
class PreferencesOutilsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function codes(Utilisateur $u): array
    {
        return collect(app(OutilsUtilisateur::class)->lister($u->fresh()))->pluck('code')->all();
    }

    private function catalogue(): array
    {
        return Outil::visibles()->pluck('code')->all();
    }

    public function test_par_defaut_l_ordre_du_catalogue(): void
    {
        $this->assertSame($this->catalogue(), $this->codes($this->u('hery')));
    }

    public function test_epingler_met_l_outil_en_tete(): void
    {
        $hery = $this->u('hery');
        $actifs = collect(app(OutilsUtilisateur::class)->lister($hery))->where('etat', 'actif')->pluck('code');
        $this->assertGreaterThanOrEqual(2, $actifs->count());
        $dernierActif = $actifs->last();

        $this->actingAs($hery)->post("/outils/{$dernierActif}/epingle")->assertSessionHas('succes', fn ($m) => str_contains($m, 'ajouté à vos favoris'));
        $liste = app(OutilsUtilisateur::class)->lister($hery->fresh());
        $this->assertSame($dernierActif, $liste[0]['code']);
        $this->assertTrue($liste[0]['epingle']);

        // Deuxième clic : retiré
        $this->actingAs($hery)->post("/outils/{$dernierActif}/epingle")->assertSessionHas('succes', fn ($m) => str_contains($m, 'retiré'));
        $this->assertSame($this->catalogue(), $this->codes($hery));
    }

    public function test_on_n_epingle_que_ses_outils_utilisables(): void
    {
        // KYC n'est pas souscrit par IMF Fanilo
        $this->actingAs($this->u('rado'))->post('/outils/kyc/epingle')->assertNotFound();
        $this->assertFalse(collect(app(OutilsUtilisateur::class)->lister($this->u('rado')))->firstWhere('code', 'kyc')['epingle']);
    }

    public function test_ordre_personnel_memorise_et_favoris_toujours_en_tete(): void
    {
        $hery = $this->u('hery');
        $inverse = array_reverse($this->catalogue());

        $this->actingAs($hery)->put('/outils/ordre', ['codes' => $inverse])->assertRedirect();
        $this->assertSame($inverse, $this->codes($hery));

        // Un favori remonte en tête, le reste garde l'ordre choisi
        $actif = collect(app(OutilsUtilisateur::class)->lister($hery->fresh()))->firstWhere('etat', 'actif')['code'];
        $this->actingAs($hery)->post("/outils/{$actif}/epingle");
        $this->assertSame([$actif, ...array_values(array_diff($inverse, [$actif]))], $this->codes($hery));

        // Les préférences de Hery ne touchent pas Rado
        $this->assertSame($this->catalogue(), $this->codes($this->u('rado')));
    }

    public function test_codes_inconnus_ignores_et_retour_a_l_ordre_par_defaut(): void
    {
        $hery = $this->u('hery');
        $this->actingAs($hery)->put('/outils/ordre', ['codes' => ['outil-pirate', ...array_reverse($this->catalogue())]])->assertSessionHasNoErrors();
        $this->assertSame(array_reverse($this->catalogue()), $this->codes($hery));

        $this->actingAs($hery)->put('/outils/ordre', ['codes' => 'pas-une-liste'])->assertSessionHasErrors('codes');

        $this->actingAs($hery)->delete('/outils/ordre')->assertSessionHas('succes');
        $this->assertSame($this->catalogue(), $this->codes($hery));
    }

    public function test_le_selecteur_des_outils_suit_le_meme_ordre(): void
    {
        $hery = $this->u('hery');
        $inverse = array_reverse($this->catalogue());
        $this->actingAs($hery)->put('/outils/ordre', ['codes' => $inverse]);

        $selecteur = app(OutilsUtilisateur::class)->pourSelecteur($hery->fresh());
        $this->assertSame($inverse, array_column($selecteur, 'code'));
        $this->assertArrayHasKey('epingle', $selecteur[0]);
    }
}
