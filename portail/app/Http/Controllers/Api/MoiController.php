<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OutilsUtilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API « moi » : utilisée par les outils (sélecteur d'applications, profil). */
class MoiController extends Controller
{
    /** GET /api/me : profil, organisation, agence, langue. */
    public function profil(Request $requete): JsonResponse
    {
        $u = $requete->user()->loadMissing('organisation', 'agence');

        return response()->json(['donnees' => [
            'id' => $u->id,
            'prenom' => $u->prenom,
            'nom' => $u->nom,
            'initiales' => $u->initiales,
            'email' => $u->email,
            'langue' => $u->langue,
            'rolePortail' => $u->role_portail,
            'organisation' => ['code' => $u->organisation->code, 'nom' => $u->organisation->nom],
            'agence' => $u->agence?->nom,
        ]]);
    }

    /** GET /api/me/apps : outils du catalogue avec leur état pour cet utilisateur. */
    public function outils(Request $requete, OutilsUtilisateur $outils): JsonResponse
    {
        $liste = collect($outils->lister($requete->user()))->map(fn (array $o) => [
            'code' => $o['code'],
            'sigle' => $o['sigle'],
            'nom' => $o['nom'],
            'couleur' => $o['couleur'],
            'etat' => $o['etat'],
            'ouvrable' => $o['ouvrable'],
            'role' => $o['role'],
            // Outil ouvrable : adresse directe ; sinon : fiche de l'outil dans le portail
            'url' => $o['ouvrable'] ? $o['url'] : route('accueil', ['outil' => $o['code']]),
        ]);

        return response()->json([
            'donnees' => $liste->values(),
            'portail' => route('accueil'),
        ]);
    }
}
