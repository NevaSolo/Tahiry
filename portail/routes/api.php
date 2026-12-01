<?php

use App\Http\Controllers\Api\MoiController;
use Illuminate\Support\Facades\Route;

// Authentification par jeton d'accès Keycloak (Authorization: Bearer …), voir VerificateurJetonKeycloak
Route::middleware(['auth:keycloak', 'throttle:120,1'])->group(function () {
    Route::get('/me', [MoiController::class, 'profil'])->name('api.moi');
    Route::get('/me/apps', [MoiController::class, 'outils'])->name('api.moi.outils');
});
