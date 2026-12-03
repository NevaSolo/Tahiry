<?php

use App\Http\Controllers\Api\DroitsController;
use App\Http\Controllers\Api\MoiController;
use Illuminate\Support\Facades\Route;

// Authentification par jeton d'accès Keycloak (Authorization: Bearer …), voir VerificateurJetonKeycloak
Route::middleware(['auth:keycloak', 'throttle:120,1'])->group(function () {
    Route::get('/me', [MoiController::class, 'profil'])->name('api.moi');
    Route::get('/me/apps', [MoiController::class, 'outils'])->name('api.moi.outils');
    // Logo de l'organisation de la personne (en-têtes de documents des outils)
    Route::get('/me/organisation/logo', [\App\Http\Controllers\ParametresController::class, 'afficherLogo'])->name('api.moi.logo');
});

// Droits d'une organisation (F-71) : jeton d'un utilisateur ou du compte de service d'un outil, vérifié par le contrôleur
Route::get('/organizations/{code}/entitlements', [DroitsController::class, 'show'])
    ->where('code', '[a-z0-9-]+')
    ->middleware('throttle:300,1')
    ->name('api.droits');
