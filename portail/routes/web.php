<?php

use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\AideController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\ConnexionKeycloakController;
use App\Http\Controllers\DemandeAbonnementController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\ImportUtilisateursController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JournalAuditController;
use App\Http\Controllers\LanceurController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParametresController;
use App\Http\Controllers\PreferencesOutilsController;
use App\Http\Controllers\LangueController;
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
    // Annonces : fermeture par l'utilisateur (F-15)
    Route::post('/annonces/{annonce}/fermer', [LanceurController::class, 'fermerAnnonce'])->name('annonces.fermer');
    // Favoris et ordre personnel (F-13)
    Route::post('/outils/{outil:code}/epingle', [PreferencesOutilsController::class, 'epingler'])->name('outils.epingler');
    Route::put('/outils/ordre', [PreferencesOutilsController::class, 'ordonner'])->middleware('throttle:60,1')->name('outils.ordonner');
    Route::delete('/outils/ordre', [PreferencesOutilsController::class, 'reinitialiser'])->name('outils.ordre.reinitialiser');
    Route::post('/outils/{outil:code}/demande-demo', [LanceurController::class, 'demanderDemo'])
        ->middleware('throttle:10,1')
        ->name('outils.demande-demo');

    // Utilisateurs de l'organisation (maquette 4) : administrateurs uniquement (UtilisateurPolicy)
    Route::get('/utilisateurs', [UtilisateurController::class, 'index'])->name('utilisateurs.index');
    // Import CSV (F-25) : aperçu sans effet, puis confirmation
    Route::get('/utilisateurs/import', [ImportUtilisateursController::class, 'index'])->name('utilisateurs.import');
    Route::get('/utilisateurs/import/modele', [ImportUtilisateursController::class, 'modele'])->name('utilisateurs.import.modele');
    Route::post('/utilisateurs/import', [ImportUtilisateursController::class, 'analyser'])->middleware('throttle:20,1')->name('utilisateurs.import.analyser');
    Route::get('/utilisateurs/import/{jeton}', [ImportUtilisateursController::class, 'show'])->whereUuid('jeton')->name('utilisateurs.import.show');
    Route::post('/utilisateurs/import/{jeton}', [ImportUtilisateursController::class, 'importer'])->whereUuid('jeton')->middleware('throttle:5,1')->name('utilisateurs.import.importer');
    Route::get('/utilisateurs/import/{jeton}/rapport', [ImportUtilisateursController::class, 'rapport'])->whereUuid('jeton')->name('utilisateurs.import.rapport');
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

    // Centre de notifications (F-40)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/recentes', [NotificationController::class, 'recentes'])->name('notifications.recentes');
    Route::get('/notifications/compteur', [NotificationController::class, 'compteur'])->name('notifications.compteur');
    Route::post('/notifications/lues', [NotificationController::class, 'toutLire'])->name('notifications.tout-lire');
    Route::get('/notifications/{notification}', [NotificationController::class, 'ouvrir'])->whereNumber('notification')->name('notifications.ouvrir');

    // Assistance (F-41) : chacun ses demandes, l'administrateur toutes celles de l'organisation
    // Aide en ligne (F-42)
    Route::get('/aide', [AideController::class, 'index'])->name('aide.index');
    Route::get('/aide/{slug}', [AideController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('aide.show');
    Route::post('/aide/{slug}/vote', [AideController::class, 'voter'])->where('slug', '[a-z0-9-]+')->middleware('throttle:30,1')->name('aide.voter');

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

    // Langue de l'interface (F-80)
    Route::patch('/compte/langue', [LangueController::class, 'update'])->name('compte.langue');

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
        Route::get('/supervision', [Admin\SupervisionController::class, 'index'])->name('supervision.index');
        Route::get('/annonces', [Admin\AnnonceController::class, 'index'])->name('annonces.index');
        Route::get('/aide', [Admin\AideController::class, 'index'])->name('aide.index');
        Route::post('/aide', [Admin\AideController::class, 'store'])->name('aide.store');
        Route::post('/aide/apercu', [Admin\AideController::class, 'apercu'])->middleware('throttle:120,1')->name('aide.apercu');
        Route::patch('/aide/{article}', [Admin\AideController::class, 'update'])->name('aide.update');
        Route::delete('/aide/{article}', [Admin\AideController::class, 'destroy'])->name('aide.destroy');
        Route::post('/annonces', [Admin\AnnonceController::class, 'store'])->name('annonces.store');
        Route::patch('/annonces/{annonce}', [Admin\AnnonceController::class, 'update'])->name('annonces.update');
        Route::post('/annonces/{annonce}/retirer', [Admin\AnnonceController::class, 'retirer'])->name('annonces.retirer');
        Route::post('/supervision/outils/{outil}/verifier', [Admin\SupervisionController::class, 'verifier'])->middleware('throttle:20,1')->name('supervision.verifier');
        Route::post('/supervision/maintenances', [Admin\SupervisionController::class, 'planifier'])->name('supervision.maintenances.store');
        Route::post('/supervision/maintenances/{maintenance}/annuler', [Admin\SupervisionController::class, 'annuler'])->name('supervision.maintenances.annuler');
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
