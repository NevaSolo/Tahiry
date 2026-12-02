<?php

namespace App\Http\Controllers;

use App\Jobs\SynchroniserUtilisateurKeycloak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Choix de la langue de l'interface par chaque utilisateur (F-80), depuis le menu du compte. */
class LangueController extends Controller
{
    public function update(Request $requete): RedirectResponse
    {
        $donnees = $requete->validate([
            'langue' => ['required', 'string', Rule::in(array_keys(config('tahiry.langues')))],
        ]);

        $utilisateur = $requete->user();
        $utilisateur->update(['langue' => $donnees['langue']]);

        // Même langue pour la page de connexion et les e-mails de Keycloak
        SynchroniserUtilisateurKeycloak::dispatch($utilisateur->id);

        return back();
    }
}
