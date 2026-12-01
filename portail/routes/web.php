<?php

use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\ConnexionKeycloakController;
use App\Http\Controllers\DemandeAbonnementController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JournalAuditController;
use App\Http\Controllers\LanceurController;
use App\Http\Controllers\ParametresController;
use App\Http\Controllers\SecuriteCompteController;
use App\Http\Controllers\SupportController;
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

    // Assistance (F-41) : chacun ses demandes, l'administrateur toutes celles de l'organisation
    Route::get('/support', [SupportController::class, 'index'])->name('support.index');
    Route::post('/support', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
    Route::get('/support/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
    Route::post('/support/{ticket}/messages', [SupportController::class, 'repondre'])->middleware('throttle:30,1')->name('support.repondre');
    Route::post('/support/{ticket}/resolu', [SupportController::class, 'resoudre'])->name('support.resoudre');
    Route::get('/support/pieces/{message}', [SupportController::class, 'piece'])->name('support.piece');

    // Paramètres de l'organisation (administrateurs) : profil, logo, agences
    Route::get('/parametres', [ParametresController::class, 'index'])->name('parametres.index');
    Route::patch('/parametres/profil', [ParametresController::class, 'profil'])->name('parametres.profil');
    Route::post('/parametres/logo', [ParametresController::class, 'logo'])->middleware('throttle:10,1')->name('parametres.logo');
    Route::delete('/parametres/logo', [ParametresController::class, 'supprimerLogo'])->name('parametres.logo.supprimer');
    Route::post('/parametres/agences', [ParametresController::class, 'creerAgence'])->name('parametres.agences.store');
    Route::patch('/parametres/agences/{agence}', [ParametresController::class, 'modifierAgence'])->name('parametres.agences.update');
    Route::delete('/parametres/agences/{agence}', [ParametresController::class, 'supprimerAgence'])->name('parametres.agences.destroy');
    Route::get('/organisation/logo', [ParametresController::class, 'afficherLogo'])->name('organisation.logo');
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

    // --- Back-office éditeur (F-60 à F-64) : super-administrateurs uniquement ---
    // (en production : servi sur admin.tahiry.mg ; en développement : préfixe /admin)
    Route::prefix('admin')->name('admin.')->middleware('super.admin')->group(function () {
        Route::get('/', Admin\TableauDeBordController::class)->name('tableau-de-bord');
        Route::get('/organisations', [Admin\OrganisationController::class, 'index'])->name('organisations.index');
        Route::post('/organisations', [Admin\OrganisationController::class, 'store'])->name('organisations.store');
        Route::get('/organisations/{organisation}', [Admin\OrganisationController::class, 'show'])->name('organisations.show');
        Route::patch('/organisations/{organisation}', [Admin\OrganisationController::class, 'update'])->name('organisations.update');
        Route::post('/organisations/{organisation}/suspendre', [Admin\OrganisationController::class, 'suspendre'])->name('organisations.suspendre');
        Route::post('/organisations/{organisation}/reactiver', [Admin\OrganisationController::class, 'reactiver'])->name('organisations.reactiver');
        Route::post('/organisations/{organisation}/invitations', [Admin\OrganisationController::class, 'inviter'])
            ->middleware('throttle:20,1')
            ->name('organisations.inviter');

        // Abonnements (depuis la fiche organisation) et factures de toutes les organisations
        Route::post('/organisations/{organisation}/abonnements', [Admin\AbonnementController::class, 'store'])->name('abonnements.store');

        // Demandes de démonstration et d'évolution d'abonnement
        Route::get('/demandes', [Admin\DemandeController::class, 'index'])->name('demandes.index');
        Route::patch('/demandes/demos/{demande}', [Admin\DemandeController::class, 'majDemo'])->name('demandes.demos.update');
        Route::patch('/demandes/abonnement/{demande}', [Admin\DemandeController::class, 'majAbonnement'])->name('demandes.abonnement.update');

        // Catalogue (outils, offres) et suivi des webhooks
        Route::get('/catalogue', [Admin\CatalogueController::class, 'index'])->name('catalogue.index');
        Route::post('/catalogue/outils', [Admin\CatalogueController::class, 'storeOutil'])->name('catalogue.outils.store');
        Route::patch('/catalogue/outils/{outil}', [Admin\CatalogueController::class, 'updateOutil'])->name('catalogue.outils.update');
        Route::post('/catalogue/outils/{outil}/secret', [Admin\CatalogueController::class, 'secretOutil'])->name('catalogue.outils.secret');
        Route::post('/catalogue/outils/{outil}/test', [Admin\CatalogueController::class, 'testerOutil'])->middleware('throttle:10,1')->name('catalogue.outils.test');
        Route::post('/catalogue/offres', [Admin\CatalogueController::class, 'storeOffre'])->name('catalogue.offres.store');
        Route::patch('/catalogue/offres/{offre}', [Admin\CatalogueController::class, 'updateOffre'])->name('catalogue.offres.update');
        Route::get('/webhooks', [Admin\WebhookController::class, 'index'])->name('webhooks.index');
        Route::get('/support', [Admin\SupportController::class, 'index'])->name('support.index');
        Route::get('/support/{ticket}', [Admin\SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
        Route::post('/support/{ticket}/messages', [Admin\SupportController::class, 'repondre'])->name('support.repondre');
        Route::patch('/support/{ticket}', [Admin\SupportController::class, 'mettreAJour'])->name('support.update');
        Route::post('/webhooks/relancer', [Admin\WebhookController::class, 'relancerTout'])->name('webhooks.relancer-tout');
        Route::post('/webhooks/{envoi}/relancer', [Admin\WebhookController::class, 'relancer'])->name('webhooks.relancer');
        Route::post('/abonnements/{abonnement}/suspendre', [Admin\AbonnementController::class, 'suspendre'])->name('abonnements.suspendre');
        Route::post('/abonnements/{abonnement}/reactiver', [Admin\AbonnementController::class, 'reactiver'])->name('abonnements.reactiver');
        Route::post('/abonnements/{abonnement}/annuler', [Admin\AbonnementController::class, 'annuler'])->name('abonnements.annuler');
        Route::get('/factures', [Admin\FactureController::class, 'index'])->name('factures.index');
        Route::post('/factures/generer', [Admin\FactureController::class, 'generer'])->name('factures.generer');
        Route::post('/factures/{facture:numero}/paiement', [Admin\FactureController::class, 'payer'])->name('factures.payer');
        Route::post('/factures/{facture:numero}/annulation', [Admin\FactureController::class, 'annuler'])->name('factures.annuler');
    });

    // Invitations (F-21) : limitées pour éviter l'envoi massif d'e-mails
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
        Route::post('/utilisateurs/{utilisateur}/invitation/renvoyer', [InvitationController::class, 'renvoyer'])->name('invitations.renvoyer');
        Route::delete('/utilisateurs/{utilisateur}/invitation', [InvitationController::class, 'annuler'])->name('invitations.annuler');
    });
});
