<?php

use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\Auth\ConnexionKeycloakController;
use App\Http\Controllers\DemandeAbonnementController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LanceurController;
use App\Http\Controllers\UtilisateurController;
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

    // Utilisateurs de l'organisation (maquette 4) : administrateurs uniquement (UtilisateurPolicy)
    Route::get('/utilisateurs', [UtilisateurController::class, 'index'])->name('utilisateurs.index');
    Route::patch('/utilisateurs/{utilisateur}', [UtilisateurController::class, 'update'])->name('utilisateurs.update');
    Route::post('/utilisateurs/{utilisateur}/desactiver', [UtilisateurController::class, 'desactiver'])->name('utilisateurs.desactiver');
    Route::post('/utilisateurs/{utilisateur}/reactiver', [UtilisateurController::class, 'reactiver'])->name('utilisateurs.reactiver');

    // Abonnement de l'organisation (maquette 5) : administrateurs et facturation (AbonnementPolicy)
    Route::get('/abonnements', [AbonnementController::class, 'index'])->name('abonnements.index');
    Route::post('/abonnements/demandes', [DemandeAbonnementController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('abonnements.demandes.store');

    // Factures de l'organisation (F-32) : administrateurs et facturation (FacturePolicy)
    Route::get('/factures', [FactureController::class, 'index'])->name('factures.index');
    Route::get('/factures/{facture:numero}/pdf', [FactureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('factures.pdf');

    // Invitations (F-21) : limitées pour éviter l'envoi massif d'e-mails
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
        Route::post('/utilisateurs/{utilisateur}/invitation/renvoyer', [InvitationController::class, 'renvoyer'])->name('invitations.renvoyer');
        Route::delete('/utilisateurs/{utilisateur}/invitation', [InvitationController::class, 'annuler'])->name('invitations.annuler');
    });
});
