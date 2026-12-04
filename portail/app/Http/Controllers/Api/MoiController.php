<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OutilsUtilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API « moi » : utilisée par les outils (sélecteur d'applications, profil). */
class MoiController extends Controller
{
    /** GET /api/me : profil, organisation (avec ses agences), agence, langue. */
    public function profil(Request $requete): JsonResponse
    {
        $u = $requete->user()->loadMissing('organisation.agences', 'agence');

        return response()->json(['donnees' => [
            'id' => $u->id,
            'prenom' => $u->prenom,
            'nom' => $u->nom,
            'initiales' => $u->initiales,
            'email' => $u->email,
            'langue' => $u->langueEffective(), // langue réellement proposée : les outils s'alignent
            'rolePortail' => $u->role_portail,
            'organisation' => [
                'code' => $u->organisation->code,
                'nom' => $u->organisation->nom,
                'fuseauHoraire' => $u->organisation->fuseau_horaire,
                // Les outils en ont besoin pour contrôler les agences (import Recouvrement, filtres)
                'agences' => $u->organisation->agences->sortBy('nom')->pluck('nom')->values(),
                // Coordonnées imprimées par les outils (en-tête des lettres de relance, documents)
                'adresse' => $u->organisation->adresse,
                'telephone' => $u->organisation->telephone,
                'email' => $u->organisation->email,
                'nif' => $u->organisation->nif,
                'stat' => $u->organisation->stat,
                // Logo : GET /api/me/organisation/logo (même jeton)
                'logo' => (bool) $u->organisation->chemin_logo,
            ],
            'agence' => $u->agence?->nom,
        ]]);
    }

    /** GET /api/me/apps : outils du catalogue avec leur état pour cet utilisateur. */
    public function outils(Request $requete, OutilsUtilisateur $outils): JsonResponse
    {
        return response()->json([
            // Même format que le sélecteur d'applications du portail (OutilsUtilisateur::pourSelecteur)
            'donnees' => $outils->pourSelecteur($requete->user()),
            'portail' => route('accueil'),
            'organisation' => $requete->user()->organisation->nom,
        ]);
    }
}
