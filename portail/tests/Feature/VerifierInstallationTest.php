<?php

namespace Tests\Feature;

use App\Console\Commands\VerifierInstallation;
use App\Jobs\BattementFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Mise en service : contrôle de l'installation, battements du planificateur et de la file d'attente. */
class VerifierInstallationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response('ok')]);
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://portail.tahiry.mg', 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.port' => 587, 'mail.from.address' => 'tahiry.envoi@gmail.com',
            'services.keycloak.client_secret' => 's', 'services.keycloak.admin_client_secret' => 's', 'queue.default' => 'database']);
    }

    public function test_installation_complete(): void
    {
        $this->artisan('schedule:run')->assertSuccessful();
        (new BattementFile)->handle(); // ce que fait le worker
        $this->assertNotNull(Cache::get(VerifierInstallation::BATTEMENT_PLANIFICATEUR));

        Mail::fake();
        $this->artisan('tahiry:verifier-installation', ['--email' => 'moi@exemple.mg'])
            ->expectsOutputToContain('Aucune erreur')->assertSuccessful();
    }

    public function test_file_d_attente_arretee_signalee(): void
    {
        $this->artisan('schedule:run');
        $this->artisan('tahiry:verifier-installation')
            ->expectsOutputToContain('sans elle, aucun e-mail ne part')
            ->assertFailed();
    }
}
