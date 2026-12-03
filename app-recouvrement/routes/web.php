<?php

use App\Http\Controllers\ActionsDossierController;
use App\Http\Controllers\ConnexionController;
use App\Http\Controllers\DossierController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\ImpayesController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PieceController;
use App\Http\Controllers\PromessesController;
use Illuminate\Support\Facades\Route;

// Connexion unique (Keycloak)
Route::get('/connexion', [ConnexionController::class, 'rediriger'])->name('connexion');
Route::get('/auth/keycloak/retour', [ConnexionController::class, 'retour'])->name('connexion.retour');
Route::get('/auth/deconnexion-sso', [ConnexionController::class, 'deconnexionSso'])->name('deconnexion.sso');
Route::post('/deconnexion', [ConnexionController::class, 'deconnecter'])->name('deconnexion');

// Pages de l'outil : connexion + droits vérifiés auprès du portail ; portée par rôle et agence (App\Services\Contexte)
Route::middleware('tahiry')->group(function () {
    Route::get('/', [ImpayesController::class, 'index'])->name('accueil');
    Route::get('/impayes/export', [ImpayesController::class, 'export'])->name('impayes.export');
    Route::get('/file', [FileController::class, 'index'])->name('file');
    Route::get('/promesses', [PromessesController::class, 'index'])->name('promesses');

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

    Route::post('/dossiers/{dossier}/pieces', [PieceController::class, 'store'])->whereNumber('dossier')->middleware('throttle:60,1')->name('pieces.store');
    Route::get('/pieces/{piece}', [PieceController::class, 'show'])->whereNumber('piece')->name('pieces.show');
    Route::get('/pieces/{piece}/telecharger', [PieceController::class, 'telecharger'])->whereNumber('piece')->name('pieces.telecharger');
    Route::get('/pieces/{piece}/miniature', [PieceController::class, 'miniature'])->whereNumber('piece')->name('pieces.miniature');
    Route::delete('/pieces/{piece}', [PieceController::class, 'destroy'])->whereNumber('piece')->name('pieces.destroy');
    Route::post('/paiements/{paiement}/annuler', [ActionsDossierController::class, 'annulerPaiement'])->whereNumber('paiement')->name('paiements.annuler');

    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('imports.store');
    Route::get('/imports/modele.csv', [ImportController::class, 'modele'])->name('imports.modele');
    Route::get('/imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
    Route::post('/imports/{import}/valider', [ImportController::class, 'valider'])->whereNumber('import')->name('imports.valider');
    Route::post('/imports/{import}/annuler', [ImportController::class, 'annuler'])->whereNumber('import')->name('imports.annuler');
    Route::get('/imports/{import}/erreurs.csv', [ImportController::class, 'erreurs'])->whereNumber('import')->name('imports.erreurs');
});
