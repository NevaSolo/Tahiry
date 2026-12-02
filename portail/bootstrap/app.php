<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
    })->create();
