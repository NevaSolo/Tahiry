<?php

use App\Http\Controllers\Auth\ConnexionKeycloakController;
use App\Http\Controllers\LanceurController;
use Illuminate\Support\Facades\Route;

// --- Connexion unique (Keycloak) ---
// Le nom « login » est celui qu'utilise Laravel pour rediriger les visiteurs non connectés.
Route::get('/connexion', [ConnexionKeycloakController::class, 'rediriger'])->name('login');
Route::get('/auth/keycloak/retour', [ConnexionKeycloakController::class, 'retour'])->name('connexion.retour');
Route::get('/connexion-impossible', [ConnexionKeycloakController::class, 'refusee'])->name('connexion.refusee');
Route::get('/auth/deconnexion-sso', [ConnexionKeycloakController::class, 'deconnexionSso'])->name('deconnexion.sso');
Route::post('/deconnexion', [ConnexionKeycloakController::class, 'deconnecter'])->name('deconnexion');

// --- Pages protégées ---
Route::middleware(['auth', 'compte.actif'])->group(function () {
    // Lanceur d'outils (maquette 2)
    Route::get('/', [LanceurController::class, 'index'])->name('accueil');
    Route::get('/outils/{outil:code}/ouvrir', [LanceurController::class, 'ouvrir'])->name('outils.ouvrir');
    Route::post('/outils/{outil:code}/demande-demo', [LanceurController::class, 'demanderDemo'])
        ->middleware('throttle:10,1')
        ->name('outils.demande-demo');
});
