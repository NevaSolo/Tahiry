<?php

use App\Http\Controllers\ActionsDossierController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ConnexionController;
use App\Http\Controllers\DossierController;
use App\Http\Controllers\EcheancesController;
use App\Http\Controllers\EcheancierPdfController;
use App\Http\Controllers\ParametresController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\ImpayesController;
use App\Http\Controllers\TableauDeBordController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LettreController;
use App\Http\Controllers\PieceController;
use App\Http\Controllers\PretController;
use App\Http\Controllers\PromessesController;
use App\Http\Controllers\RapportController;
use Illuminate\Support\Facades\Route;

// Connexion unique (Keycloak)
Route::get('/connexion', [ConnexionController::class, 'rediriger'])->name('connexion');
Route::get('/auth/keycloak/retour', [ConnexionController::class, 'retour'])->name('connexion.retour');
Route::get('/auth/deconnexion-sso', [ConnexionController::class, 'deconnexionSso'])->name('deconnexion.sso');
Route::post('/deconnexion', [ConnexionController::class, 'deconnecter'])->name('deconnexion');

// Pages de l'outil : connexion + droits vérifiés auprès du portail ; portée par rôle et agence (App\Services\Contexte)
Route::middleware('tahiry')->group(function () {
    // Accueil : tableau de bord (lot 3) ; la liste des impayés a sa propre adresse
    Route::get('/', TableauDeBordController::class)->name('accueil');
    Route::get('/impayes', [ImpayesController::class, 'index'])->name('impayes');
    Route::get('/impayes/export', [ImpayesController::class, 'export'])->middleware('throttle:20,1')->name('impayes.export');
    // Rapports par agent et par agence, évolution du PAR, export Excel (lot 3)
    Route::get('/rapports', [RapportController::class, 'index'])->name('rapports');
    Route::get('/rapports/export', [RapportController::class, 'export'])->middleware('throttle:20,1')->name('rapports.export');
    // Clients connus de l'outil, avec tous leurs prêts
    Route::get('/clients', [ClientController::class, 'index'])->name('clients');
    Route::get('/clients/export', [ClientController::class, 'export'])->middleware('throttle:20,1')->name('clients.export');
    Route::get('/clients/{debiteur}', [ClientController::class, 'show'])->whereNumber('debiteur')->name('clients.show');
    Route::get('/file', [FileController::class, 'index'])->name('file');
    // Échéances des prêts avec échéancier : aujourd'hui, à venir, en retard
    Route::get('/echeances', [EcheancesController::class, 'index'])->name('echeances');
    Route::get('/promesses', [PromessesController::class, 'index'])->name('promesses');

    // Prêts gérés avec un échéancier (mensualités, taux annuel, pénalités)
    Route::get('/prets/nouveau', [PretController::class, 'create'])->name('prets.create');
    Route::post('/prets', [PretController::class, 'store'])->name('prets.store');
    Route::post('/prets/apercu', [PretController::class, 'apercu'])->middleware('throttle:120,1')->name('prets.apercu');
    Route::get('/prets/{dossier}/modifier', [PretController::class, 'edit'])->whereNumber('dossier')->name('prets.edit');
    Route::put('/prets/{dossier}', [PretController::class, 'update'])->whereNumber('dossier')->name('prets.update');
    Route::get('/dossiers/nouveau', [DossierController::class, 'create'])->name('dossiers.create');
    Route::post('/dossiers', [DossierController::class, 'store'])->name('dossiers.store');
    Route::get('/dossiers/{dossier}', [DossierController::class, 'show'])->whereNumber('dossier')->name('dossiers.show');
    Route::get('/dossiers/{dossier}/modifier', [DossierController::class, 'edit'])->whereNumber('dossier')->name('dossiers.edit');
    Route::put('/dossiers/{dossier}', [DossierController::class, 'update'])->whereNumber('dossier')->name('dossiers.update');

    Route::post('/dossiers/{dossier}/relances', [ActionsDossierController::class, 'relance'])->whereNumber('dossier')->name('dossiers.relance');
    Route::post('/dossiers/{dossier}/paiements', [ActionsDossierController::class, 'paiement'])->whereNumber('dossier')->name('dossiers.paiement');
    Route::post('/dossiers/{dossier}/regulariser', [ActionsDossierController::class, 'regulariser'])->whereNumber('dossier')->name('dossiers.regulariser');
    Route::post('/dossiers/{dossier}/affecter', [ActionsDossierController::class, 'affecter'])->whereNumber('dossier')->name('dossiers.affecter');
    Route::post('/dossiers/affecter', [ActionsDossierController::class, 'affecterLot'])->name('dossiers.affecter-lot');
    // Lettres de relance en PDF (lot 3)
    Route::post('/dossiers/{dossier}/lettres', [LettreController::class, 'imprimer'])->whereNumber('dossier')->middleware('throttle:60,1')->name('lettres.imprimer');
    Route::post('/lettres/lot', [LettreController::class, 'lot'])->middleware('throttle:20,1')->name('lettres.lot');

    Route::post('/dossiers/{dossier}/pieces', [PieceController::class, 'store'])->whereNumber('dossier')->middleware('throttle:60,1')->name('pieces.store');
    Route::get('/pieces/{piece}', [PieceController::class, 'show'])->whereNumber('piece')->name('pieces.show');
    Route::get('/pieces/{piece}/telecharger', [PieceController::class, 'telecharger'])->whereNumber('piece')->name('pieces.telecharger');
    Route::get('/pieces/{piece}/miniature', [PieceController::class, 'miniature'])->whereNumber('piece')->name('pieces.miniature');
    Route::delete('/pieces/{piece}', [PieceController::class, 'destroy'])->whereNumber('piece')->name('pieces.destroy');
    Route::post('/paiements/{paiement}/annuler', [ActionsDossierController::class, 'annulerPaiement'])->whereNumber('paiement')->name('paiements.annuler');

    // Paramètres de l'organisation (administrateur) et échéancier imprimable
    Route::get('/parametres', [ParametresController::class, 'index'])->name('parametres');
    Route::put('/parametres/regles', [ParametresController::class, 'regles'])->name('parametres.regles');
    Route::put('/parametres/lettres/{modele}', [ParametresController::class, 'lettre'])->name('parametres.lettre');
    Route::post('/parametres/lettres/{modele}/reinitialiser', [ParametresController::class, 'reinitialiserLettre'])->name('parametres.lettre.reinitialiser');
    Route::get('/parametres/lettres/{modele}/apercu', [ParametresController::class, 'apercuLettre'])->middleware('throttle:30,1')->name('parametres.lettre.apercu');
    Route::get('/prets/{dossier}/echeancier.pdf', EcheancierPdfController::class)->whereNumber('dossier')->middleware('throttle:60,1')->name('prets.echeancier-pdf');

    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('imports.store');
    Route::get('/imports/modele.csv', [ImportController::class, 'modele'])->name('imports.modele');
    Route::get('/imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
    Route::post('/imports/{import}/valider', [ImportController::class, 'valider'])->whereNumber('import')->name('imports.valider');
    Route::post('/imports/{import}/annuler', [ImportController::class, 'annuler'])->whereNumber('import')->name('imports.annuler');
    Route::get('/imports/{import}/erreurs.csv', [ImportController::class, 'erreurs'])->whereNumber('import')->name('imports.erreurs');
});
