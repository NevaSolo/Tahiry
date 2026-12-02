<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(replace: [
            ValidateCsrfToken::class => \App\Http\Middleware\VerifierJetonCsrf::class,
        ]);

        $middleware->alias([
            'tahiry' => \App\Http\Middleware\ExigerConnexionTahiry::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Les webhooks du portail (api/*) reçoivent toujours du JSON ; les personnes, les pages d'erreur Tahiry
        // (resources/views/errors). En production, APP_DEBUG=false : l'erreur 500 n'affiche aucun détail technique.
        $exceptions->shouldRenderJsonWhen(fn (Request $requete) => $requete->is('api/*') || $requete->expectsJson());
    })->create();
