<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Pages d'erreur de l'outil en français, aux couleurs de Recouvrement, avec retour au portail. */
class PagesErreurTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.portail.url' => self::PORTAIL]);

        Route::middleware('web')->group(function () {
            Route::get('/test-erreur/{code}', fn (int $code) => abort($code));
            Route::get('/test-erreur-403-motif', fn () => abort(403, 'Réservé aux agents de recouvrement.'));
            Route::get('/test-erreur-500', fn () => throw new RuntimeException('Détail technique secret'));
        });
    }

    public function test_page_introuvable(): void
    {
        $this->get('/cette-page-n-existe-pas')
            ->assertNotFound()
            ->assertSee('<html lang="fr"', false)
            ->assertSee('Recouvrement')
            ->assertSee('Page introuvable')
            ->assertSee('href="'.self::PORTAIL.'/"', false)
            ->assertSee('Retour au portail')
            ->assertDontSee('Not Found');
    }

    public function test_acces_refuse(): void
    {
        $this->get('/test-erreur/403')
            ->assertForbidden()
            ->assertSee('Accès refusé')
            ->assertDontSee('Forbidden');

        $this->get('/test-erreur-403-motif')
            ->assertForbidden()
            ->assertSee('Réservé aux agents de recouvrement.');
    }

    public function test_erreur_serveur_sans_detail_technique(): void
    {
        config(['app.debug' => false]);

        $this->get('/test-erreur-500')
            ->assertStatus(500)
            ->assertSee('Une erreur est survenue')
            ->assertSee('Réessayer')
            ->assertDontSee('Détail technique secret');
    }

    public function test_autres_codes(): void
    {
        $this->get('/test-erreur/419')->assertStatus(419)->assertSee('Page expirée');
        $this->get('/test-erreur/429')->assertStatus(429)->assertSee('Trop de demandes');
        $this->get('/test-erreur/503')->assertStatus(503)->assertSee('Maintenance en cours');
    }

    public function test_les_webhooks_recoivent_du_json(): void
    {
        $this->post('/api/webhooks/inconnu')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }
}
