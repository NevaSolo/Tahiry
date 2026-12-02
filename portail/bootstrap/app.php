<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\AppliquerLangue::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'compte.actif' => \App\Http\Middleware\VerifierCompteActif::class,
            'super.admin' => \App\Http\Middleware\ExigerSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // L'API répond toujours en JSON (jamais de redirection vers la page de connexion)
        $exceptions->shouldRenderJsonWhen(fn (Request $requete) => $requete->is('api/*') || $requete->expectsJson());

        $exceptions->render(function (AuthenticationException $e, Request $requete) {
            if ($requete->is('api/*')) {
                return response()->json(['message' => 'Jeton d\'accès absent, invalide ou expiré.'], 401);
            }

            // Session expirée pendant une navigation Inertia : navigation complète vers la connexion Keycloak
            // (une redirection classique serait suivie en arrière-plan et bloquée par le navigateur).
            if ($requete->header('X-Inertia')) {
                return Inertia::location(route('login'));
            }
        });

        // Erreurs pendant une navigation Inertia : sans cela, la page d'erreur s'afficherait dans une fenêtre
        // superposée. En lecture (GET), rechargement complet de l'adresse : la page d'erreur Tahiry (resources/views/errors)
        // s'affiche en pleine page. Après un envoi de formulaire, retour à l'écran avec un message.
        $exceptions->respond(function (SymfonyResponse $reponse, Throwable $e, Request $requete) {
            $statut = $reponse->getStatusCode();
            $gere = [403, 404, 419, 429, 500, 503];

            if (! $requete->header('X-Inertia') || ! in_array($statut, $gere, true) || ($statut >= 500 && config('app.debug'))) {
                return $reponse;
            }

            if ($statut === 419) {
                return back()->with('erreur', __('La page avait expiré : recommencez votre action.'));
            }

            if ($requete->isMethod('GET')) {
                return Inertia::location($requete->fullUrl());
            }

            $message = $e->getMessage();

            return back()->with('erreur', match ($statut) {
                403 => $message && ! str_starts_with($message, 'This action') ? __($message) : __('Vous n’avez pas les droits nécessaires pour cette action.'),
                404 => __('Cet élément n’existe plus : la page a peut-être été modifiée entre-temps.'),
                429 => __('Trop de demandes en peu de temps : patientez une minute puis réessayez.'),
                default => __('Une erreur est survenue. L’équipe Tahiry est prévenue : réessayez dans quelques instants.'),
            });
        });
    })->create();
