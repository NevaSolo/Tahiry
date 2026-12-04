<?php

namespace Tests\Feature;

use App\Console\Commands\VerifierInstallation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Mise en service : contrôle de l'installation et battement du planificateur. */
class VerifierInstallationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response('ok')]);
        config(['services.keycloak.client_secret' => 'secret', 'services.portail.secret_webhook' => 'secret']);
    }

    private function production(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://recouvrement.tahiry.mg', 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.port' => 587, 'mail.from.address' => 'tahiry.envoi@gmail.com']);
    }

    public function test_installation_de_production_complete(): void
    {
        $this->production();
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertNotNull(Cache::get(VerifierInstallation::BATTEMENT), 'Le planificateur laisse son battement');

        Mail::fake();
        $this->artisan('recouvrement:verifier-installation', ['--email' => 'moi@exemple.mg'])
            ->expectsOutputToContain('Aucune erreur')
            ->assertSuccessful();
    }

    public function test_erreurs_signalees(): void
    {
        $this->production();
        config(['app.debug' => true, 'mail.mailers.smtp.host' => 'mailpit', 'mail.from.address' => 'no-reply@tahiry.local']);

        $this->artisan('recouvrement:verifier-installation')
            ->expectsOutputToContain('APP_DEBUG=true')
            ->expectsOutputToContain('jamais passé')
            ->expectsOutputToContain('4 erreur(s)')
            ->assertFailed();
    }
}
