<?php

namespace App\Http\Controllers;

use App\Actions\Utilisateurs\GererInvitations;
use App\Http\Requests\InviterUtilisateurRequest;
use App\Models\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Invitations d'utilisateurs (F-21). */
class InvitationController extends Controller
{
    public function __construct(private readonly GererInvitations $invitations) {}

    public function store(InviterUtilisateurRequest $requete): RedirectResponse
    {
        $invite = $this->invitations->inviter($requete->user(), $requete->validated());

        return back()->with('succes', "Invitation envoyée à {$invite->email}. Le lien est valable 72 heures.");
    }

    public function renvoyer(Request $requete, Utilisateur $utilisateur): RedirectResponse
    {
        Gate::authorize('update', $utilisateur);
        $this->invitations->renvoyer($requete->user(), $utilisateur);

        return back()->with('succes', "Invitation renvoyée à {$utilisateur->email}. Le nouveau lien est valable 72 heures.");
    }

    public function annuler(Request $requete, Utilisateur $utilisateur): RedirectResponse
    {
        Gate::authorize('update', $utilisateur);
        $email = $utilisateur->email;
        $this->invitations->annuler($requete->user(), $utilisateur);

        return back()->with('succes', "L'invitation de {$email} est annulée.");
    }
}
