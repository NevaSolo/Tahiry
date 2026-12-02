<?php

namespace App\Http\Controllers;

use App\Actions\Utilisateurs\ChangerStatutUtilisateur;
use App\Actions\Utilisateurs\ModifierUtilisateur;
use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Http\Requests\ModifierUtilisateurRequest;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Écran Utilisateurs de l'organisation (maquette 4, exigences F-20 à F-23). */
class UtilisateurController extends Controller
{
    public function index(Request $requete): Response
    {
        Gate::authorize('viewAny', Utilisateur::class);

        /** @var Utilisateur $acteur */
        $acteur = $requete->user();
        $organisation = $acteur->organisation;
        $filtres = $requete->only('recherche', 'role', 'outil', 'statut');

        $utilisateurs = Utilisateur::query()
            ->where('organisation_id', $organisation->id)
            ->with(['outils:id,code,sigle,nom,couleur', 'agence:id,nom', 'invitationEnAttente'])
            ->when($filtres['recherche'] ?? null, function ($q, $terme) {
                $q->where(fn ($q) => $q
                    ->where('prenom', 'like', "%{$terme}%")
                    ->orWhere('nom', 'like', "%{$terme}%")
                    ->orWhere('email', 'like', "%{$terme}%"));
            })
            ->when($filtres['role'] ?? null, fn ($q, $role) => $q->where('role_portail', $role))
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->when($filtres['outil'] ?? null, fn ($q, $code) => $q->whereHas('outils', fn ($q) => $q->where('code', $code)))
            ->orderByRaw("CASE statut WHEN 'actif' THEN 0 WHEN 'invite' THEN 1 ELSE 2 END")
            ->orderBy('prenom')
            ->orderBy('nom')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Utilisateur $u) => [
                'id' => $u->id,
                'prenom' => $u->prenom,
                'nom' => $u->nom,
                'nomComplet' => $u->nom_complet,
                'initiales' => $u->initiales,
                'email' => $u->email,
                'telephone' => $u->telephone,
                'agence' => $u->agence?->nom,
                'rolePortail' => $u->role_portail,
                'statut' => $u->statut,
                'derniereConnexion' => $u->derniere_connexion_le?->toIso8601String(),
                'estMoi' => $u->is($acteur),
                'modifiable' => $acteur->can('update', $u),
                'acces' => $u->outils->map(fn (Outil $o) => [
                    'code' => $o->code, 'sigle' => $o->sigle, 'nom' => $o->nom, 'couleur' => $o->couleur, 'role' => $o->pivot->role,
                ])->values(),
                'invitation' => $u->invitationEnAttente ? [
                    'envoyeeLe' => $u->invitationEnAttente->envoyee_le?->toIso8601String(),
                    'expireLe' => $u->invitationEnAttente->expire_le->toIso8601String(),
                    'expiree' => $u->invitationEnAttente->estExpiree(),
                    'nombreEnvois' => $u->invitationEnAttente->nombre_envois,
                ] : null,
            ]);

        $abonnement = $organisation->abonnementEnVigueur;

        return Inertia::render('Utilisateurs/Index', [
            'utilisateurs' => $utilisateurs,
            'filtres' => $filtres,
            'compteurs' => [
                'actifs' => Utilisateur::where('organisation_id', $organisation->id)->where('statut', 'actif')->count(),
                'total' => Utilisateur::where('organisation_id', $organisation->id)->count(),
                'invitations' => Utilisateur::where('organisation_id', $organisation->id)->where('statut', 'invite')->count(),
                'limite' => $abonnement?->limiteUtilisateurs(),
            ],
            'agences' => $organisation->agences()->orderBy('nom')->get(['id', 'nom']),
            'organisation' => ['nom' => $organisation->nom, 'type' => $organisation->type],
            // Outils attribuables (souscrits) avec leurs rôles, pour le panneau de modification et le filtre
            'outilsSouscrits' => OutilsSouscrits::pour($organisation)->map(fn (Outil $o) => [
                'code' => $o->code, 'sigle' => $o->sigle, 'nom' => $o->nom, 'couleur' => $o->couleur, 'roles' => $o->roles_json,
            ])->values(),
            'rolesPortail' => ModifierUtilisateur::ROLES_ATTRIBUABLES,
        ]);
    }

    public function update(ModifierUtilisateurRequest $requete, Utilisateur $utilisateur, ModifierUtilisateur $modifier): RedirectResponse
    {
        $modifier->executer($requete->user(), $utilisateur, $requete->validated('role_portail'), $requete->validated('acces'));

        return back()->with('succes', __('Les accès de :nom ont été mis à jour.', ['nom' => $utilisateur->nom_complet]));
    }

    public function desactiver(Request $requete, Utilisateur $utilisateur, ChangerStatutUtilisateur $statut): RedirectResponse
    {
        Gate::authorize('update', $utilisateur);
        $statut->desactiver($requete->user(), $utilisateur);

        return back()->with('succes', __("Le compte de :nom est désactivé. Il n'a plus accès au portail ni aux outils.", ['nom' => $utilisateur->nom_complet]));
    }

    public function reactiver(Request $requete, Utilisateur $utilisateur, ChangerStatutUtilisateur $statut): RedirectResponse
    {
        Gate::authorize('update', $utilisateur);
        $statut->reactiver($requete->user(), $utilisateur);

        return back()->with('succes', __('Le compte de :nom est réactivé.', ['nom' => $utilisateur->nom_complet]));
    }
}
