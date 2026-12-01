<?php

use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\Auth\ConnexionKeycloakController;
use App\Http\Controllers\DemandeAbonnementController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JournalAuditController;
use App\Http\Controllers\LanceurController;
use App\Http\Controllers\SecuriteCompteController;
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

    // Journal d'audit de l'organisation (F-50) : administrateurs (JournalAuditPolicy)
    Route::get('/journal', [JournalAuditController::class, 'index'])->name('journal.index');
    Route::get('/journal/export', [JournalAuditController::class, 'exporter'])
        ->middleware('throttle:10,1')
        ->name('journal.export');

    // Sécurité du compte : double authentification (F-03)
    Route::get('/compte/securite', [SecuriteCompteController::class, 'index'])->name('compte.securite');
    Route::middleware('throttle:10,1')->group(function () {
        Route::get('/compte/securite/activer', [SecuriteCompteController::class, 'activer'])->name('compte.securite.activer');
        Route::get('/compte/securite/mot-de-passe', [SecuriteCompteController::class, 'motDePasse'])->name('compte.securite.mot-de-passe');
        Route::post('/compte/securite/remplacer', [SecuriteCompteController::class, 'remplacer'])->name('compte.securite.remplacer');
        Route::delete('/compte/securite/double-authentification', [SecuriteCompteController::class, 'retirer'])->name('compte.securite.retirer');
        // Administrateur : état et réinitialisation pour un utilisateur de l'organisation
        Route::get('/utilisateurs/{utilisateur}/double-authentification', [SecuriteCompteController::class, 'etatUtilisateur'])->name('utilisateurs.2fa');
        Route::delete('/utilisateurs/{utilisateur}/double-authentification', [SecuriteCompteController::class, 'reinitialiser'])->name('utilisateurs.2fa.reinitialiser');
    });

    // Invitations (F-21) : limitées pour éviter l'envoi massif d'e-mails
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
        Route::post('/utilisateurs/{utilisateur}/invitation/renvoyer', [InvitationController::class, 'renvoyer'])->name('invitations.renvoyer');
        Route::delete('/utilisateurs/{utilisateur}/invitation', [InvitationController::class, 'annuler'])->name('invitations.annuler');
    });
});
