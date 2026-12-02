<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Pages d'erreur 403 / 404 / 419 / 429 / 500 / 503 en français (et malgache), aux couleurs Tahiry. */
class PagesErreurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);

        // Routes de test pour les erreurs qu'aucun écran ne provoque à la demande
        Route::middleware('web')->group(function () {
            Route::get('/test-erreur/{code}', fn (int $code) => abort($code));
            Route::get('/test-erreur-500', fn () => throw new RuntimeException('Détail technique secret'));
            Route::post('/test-erreur-419', fn () => throw new TokenMismatchException);
        });
    }

    private function utilisateur(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    /** En-têtes d'une navigation Inertia (même version des fichiers que le serveur : pas de rechargement forcé). */
    private function inertia(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
    }

    public function test_page_introuvable(): void
    {
        $this->get('/cette-page-n-existe-pas')
            ->assertNotFound()
            ->assertSee('<html lang="fr"', false)
            ->assertSee('Page introuvable')
            ->assertSee('Retour à l’accueil')
            ->assertDontSee('Not Found');
    }

    public function test_acces_refuse_avec_le_motif_du_portail(): void
    {
        $this->actingAs($this->utilisateur('rado@exemple.mg'))->get('/parametres')
            ->assertForbidden()
            ->assertSee('Accès refusé')
            ->assertSee('Réservé aux administrateurs de l’organisation.');

        $this->actingAs($this->utilisateur('hery@exemple.mg'))->get('/admin')
            ->assertForbidden()
            ->assertSee('Réservé à l’équipe Tahiry.');
    }

    public function test_acces_refuse_sans_le_texte_anglais_de_laravel(): void
    {
        $this->get('/test-erreur/403')
            ->assertForbidden()
            ->assertSee('Accès refusé')
            ->assertDontSee('Forbidden')
            ->assertDontSee('This action');
    }

    public function test_page_d_erreur_en_malagasy(): void
    {
        $rado = $this->utilisateur('rado@exemple.mg');
        $rado->update(['langue' => 'mg']);

        $this->actingAs($rado)->get('/parametres')
            ->assertForbidden()
            ->assertSee('<html lang="mg"', false)
            ->assertSee('Tsy azo idirana')
            ->assertSee("Ho an'ny mpitantana ny fikambanana ihany.")
            ->assertSee("Hiverina any amin'ny fandraisana");
    }

    public function test_erreur_serveur_sans_detail_technique(): void
    {
        config(['app.debug' => false]);

        $this->get('/test-erreur-500')
            ->assertStatus(500)
            ->assertSee('Une erreur est survenue')
            ->assertSee('Réessayer')
            ->assertSee(config('tahiry.support.email'))
            ->assertDontSee('Détail technique secret');
    }

    public function test_autres_codes(): void
    {
        $this->get('/test-erreur/419')->assertStatus(419)->assertSee('Page expirée');
        $this->get('/test-erreur/429')->assertStatus(429)->assertSee('Trop de demandes');
        $this->get('/test-erreur/503')->assertStatus(503)->assertSee('Maintenance en cours');
    }

    public function test_navigation_inertia_recharge_la_page_pour_afficher_l_erreur(): void
    {
        // Sinon Inertia afficherait la page d'erreur dans une fenêtre superposée
        $this->actingAs($this->utilisateur('rado@exemple.mg'))
            ->get('/parametres', $this->inertia())
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/parametres'));
    }

    public function test_formulaire_inertia_refuse_revient_avec_un_message(): void
    {
        $this->actingAs($this->utilisateur('rado@exemple.mg'))
            ->from('/')
            ->delete('/parametres/logo', [], $this->inertia())
            ->assertRedirect('/')
            ->assertSessionHas('erreur', 'Réservé aux administrateurs de l’organisation.');
    }

    public function test_page_expiree_pendant_un_formulaire_inertia(): void
    {
        $this->from('/')->post('/test-erreur-419', [], $this->inertia())
            ->assertRedirect('/')
            ->assertSessionHas('erreur', 'La page avait expiré : recommencez votre action.');
    }

    public function test_en_developpement_l_erreur_serveur_reste_detaillee(): void
    {
        config(['app.debug' => true]);

        $this->get('/test-erreur-500', $this->inertia())
            ->assertStatus(500)
            ->assertSee('Détail technique secret');
    }
}
