<?php

use App\Http\Controllers\ConnexionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Connexion unique (Keycloak)
Route::get('/connexion', [ConnexionController::class, 'rediriger'])->name('connexion');
Route::get('/auth/keycloak/retour', [ConnexionController::class, 'retour'])->name('connexion.retour');
Route::get('/auth/deconnexion-sso', [ConnexionController::class, 'deconnexionSso'])->name('deconnexion.sso');
Route::post('/deconnexion', [ConnexionController::class, 'deconnecter'])->name('deconnexion');

// Pages de l'outil : connexion + droits vérifiés auprès du portail
Route::middleware('tahiry')->group(function () {
    // Page provisoire : prouve la connexion unique. Les écrans de recouvrement viendront ensuite.
    Route::get('/', function (Request $requete) {
        return view('accueil', [
            'utilisateur' => $requete->session()->get('utilisateur'),
            'roleOutil' => $requete->attributes->get('role_portail_outil'),
            'outils' => $requete->attributes->get('outils_tahiry'),
            'organisation' => $requete->attributes->get('organisation_tahiry'),
            'jetonExpireLe' => $requete->session()->get('keycloak.expire_le'),
        ]);
    })->name('accueil');
});
