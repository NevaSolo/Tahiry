<?php

namespace App\Providers;

use App\Services\VerificateurJetonKeycloak;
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
        //
    }

    public function boot(): void
    {
        // Ajoute le pilote « keycloak » à Socialite
        Event::listen(SocialiteWasCalled::class, [KeycloakExtendSocialite::class, 'handle']);

        // Canal « cloche » des notifications : historique affiché sous la cloche du portail (F-40)
        Notification::extend('cloche', fn () => new \App\Notifications\Canaux\Cloche);

        // Garde « keycloak » de l'API : utilisateur déduit du jeton Bearer
        Auth::viaRequest('jeton-keycloak', fn (Request $requete) => app(VerificateurJetonKeycloak::class)
            ->utilisateurDepuis($requete->bearerToken()));
    }
}
