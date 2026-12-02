<?php

namespace App\Providers;

use App\Services\VerificateurJetonKeycloak;
use App\Sms\Expediteur;
use App\Sms\PiloteJournal;
use InvalidArgumentException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Keycloak\KeycloakExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Envoi des SMS : pilote choisi par SMS_PILOTE (config/services.php)
        $this->app->singleton(Expediteur::class, fn () => match (config('services.sms.pilote')) {
            'journal' => new PiloteJournal((string) config('services.sms.expediteur')),
            default => throw new InvalidArgumentException('Pilote SMS inconnu : « '.config('services.sms.pilote').' » (SMS_PILOTE).'),
        });
    }

    public function boot(): void
    {
        // Ajoute le pilote « keycloak » à Socialite
        Event::listen(SocialiteWasCalled::class, [KeycloakExtendSocialite::class, 'handle']);

        // Canal « cloche » des notifications : historique affiché sous la cloche du portail (F-40)
        Notification::extend('cloche', fn () => new \App\Notifications\Canaux\Cloche);

        // Canal « sms » des notifications (F-21, F-31)
        Notification::extend('sms', fn ($app) => new \App\Notifications\Canaux\Sms($app->make(Expediteur::class)));

        // Garde « keycloak » de l'API : utilisateur déduit du jeton Bearer
        Auth::viaRequest('jeton-keycloak', fn (Request $requete) => app(VerificateurJetonKeycloak::class)
            ->utilisateurDepuis($requete->bearerToken()));
    }
}
