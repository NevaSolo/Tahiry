<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Demandes\SuiviDemandes;
use App\Http\Controllers\Controller;
use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Suivi des demandes de démonstration et d'évolution d'abonnement (F-64). */
class DemandeController extends Controller
{
    public function index(Request $requete): Response
    {
        $filtres = $requete->validate([
            'onglet' => ['nullable', 'in:demos,abonnement'],
            'statut' => ['nullable', 'string', 'max:20'],
            'assignee' => ['nullable', 'string', 'max:20'],
            'demande' => ['nullable', 'integer'],
        ]);
        $onglet = $filtres['onglet'] ?? 'demos';
        $demo = $onglet === 'demos';
        $modele = $demo ? DemandeDemo::class : DemandeAbonnement::class;
        $acteur = $requete->user();

        $demandes = $modele::query()
            ->with(['organisation:id,nom,code', 'utilisateur:id,prenom,nom,email,telephone', 'outil:id,nom', 'assignee:id,prenom,nom'])
            ->when(! $demo, fn ($q) => $q->with('offre:id,nom'))
            ->when($filtres['statut'] ?? 'ouvertes', fn (Builder $q, $s) => match ($s) {
                'ouvertes' => $q->whereIn('statut', $modele::STATUTS_OUVERTS),
                'toutes' => $q,
                default => $q->where('statut', $s),
            })
            ->when($filtres['assignee'] ?? null, fn (Builder $q, $a) => match ($a) {
                'moi' => $q->where('assignee_a', $acteur->id),
                'personne' => $q->whereNull('assignee_a'),
                default => $q->where('assignee_a', (int) $a),
            })
            ->orderByRaw("CASE WHEN statut = 'nouvelle' THEN 0 ELSE 1 END")
            ->orderByDesc('cree_le')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($d) => $this->resume($d));

        // La demande ciblée par le lien de l'e-mail, même si elle n'est pas dans la page affichée
        $ciblee = isset($filtres['demande']) ? $modele::find($filtres['demande']) : null;

        return Inertia::render('Admin/Demandes/Index', [
            'onglet' => $onglet,
            'demandes' => $demandes,
            'filtres' => ['statut' => $filtres['statut'] ?? 'ouvertes', 'assignee' => $filtres['assignee'] ?? null],
            'demandeOuverte' => $ciblee ? $this->resume($ciblee->load(['organisation', 'utilisateur', 'outil', 'assignee'])) : null,
            'compteurs' => [
                'demos' => DemandeDemo::whereIn('statut', DemandeDemo::STATUTS_OUVERTS)->count(),
                'abonnement' => DemandeAbonnement::ouvertes()->count(),
            ],
            'statuts' => $modele::STATUTS,
            'equipe' => Utilisateur::where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)->where('statut', 'actif')->orderBy('prenom')->get()
                ->map(fn (Utilisateur $u) => ['id' => $u->id, 'nom' => $u->nom_complet, 'moi' => $u->id === $acteur->id]),
        ]);
    }

    public function majDemo(Request $requete, DemandeDemo $demande, SuiviDemandes $suivi): RedirectResponse
    {
        $suivi->mettreAJourDemo($demande, $this->valider($requete, DemandeDemo::STATUTS), $requete->user());

        return back()->with('succes', 'Demande de démonstration mise à jour.');
    }

    public function majAbonnement(Request $requete, DemandeAbonnement $demande, SuiviDemandes $suivi): RedirectResponse
    {
        $donnees = $this->valider($requete, DemandeAbonnement::STATUTS, [
            'reponse' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => $requete->input('statut') === 'refusee')],
        ]);

        $etaitFermee = in_array($demande->statut, DemandeAbonnement::STATUTS_FERMES, true);
        $suivi->mettreAJourAbonnement($demande, $donnees, $requete->user());
        $prevenu = ! $etaitFermee && in_array($demande->statut, DemandeAbonnement::STATUTS_FERMES, true);

        return back()->with('succes', $prevenu
            ? 'Demande clôturée : le demandeur est prévenu par e-mail et voit la réponse dans son espace Abonnements.'
            : 'Demande mise à jour.');
    }

    private function valider(Request $requete, array $statuts, array $regles = []): array
    {
        return $requete->validate($regles + [
            'statut' => ['sometimes', 'required', Rule::in($statuts)],
            'assignee_a' => ['sometimes', 'nullable', Rule::exists('utilisateurs', 'id')->where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)],
            'note_interne' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ], [
            'reponse.required' => 'Expliquez au client pourquoi sa demande est refusée : la réponse lui est envoyée.',
            'assignee_a.exists' => 'Seul un membre de l’équipe Tahiry peut prendre une demande en charge.',
        ]);
    }

    private function resume(DemandeDemo|DemandeAbonnement $d): array
    {
        $demo = $d instanceof DemandeDemo;

        return [
            'id' => $d->id,
            'genre' => $demo ? 'demo' : 'abonnement',
            'type' => $demo ? 'demo' : $d->type,
            'libelle' => $demo ? "Démonstration · {$d->outil?->nom}" : DemandeAbonnement::LIBELLES_TYPES[$d->type].($d->outil ? " · {$d->outil->nom}" : '').($d->offre ? " · {$d->offre->nom}" : '').($d->nombre_utilisateurs ? " · +{$d->nombre_utilisateurs} utilisateurs" : ''),
            'organisation' => ['id' => $d->organisation_id, 'nom' => $d->organisation?->nom],
            'demandeur' => $d->utilisateur ? ['nom' => $d->utilisateur->nom_complet, 'email' => $d->utilisateur->email, 'telephone' => $d->utilisateur->telephone] : null,
            'message' => $d->message,
            'statut' => $d->statut,
            'ouverte' => in_array($d->statut, $d::STATUTS_OUVERTS, true),
            'assignee' => $d->assignee ? ['id' => $d->assignee->id, 'nom' => $d->assignee->nom_complet] : null,
            'noteInterne' => $d->note_interne,
            'reponse' => $demo ? null : $d->reponse,
            'creeLe' => $d->cree_le?->toIso8601String(),
            'traiteeLe' => $d->traitee_le?->toIso8601String(),
        ];
    }
}
