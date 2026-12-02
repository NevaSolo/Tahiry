<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Annonce;
use App\Models\AnnonceFermee;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use App\Services\DiffusionAnnonces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Annonces du lanceur (F-15) : publication, programmation, ciblage, retrait. */
class AnnonceController extends Controller
{
    public const ROLES = [Utilisateur::ROLE_ADMIN_ORGANISATION, Utilisateur::ROLE_FACTURATION, Utilisateur::ROLE_UTILISATEUR];

    public function index(): Response
    {
        $organisations = Organisation::where('type', '!=', 'editeur')->orderBy('nom')->get(['id', 'nom']);
        $noms = $organisations->pluck('nom', 'id');

        return Inertia::render('Admin/Annonces/Index', [
            'annonces' => Annonce::orderByRaw('CASE WHEN retiree_le IS NULL THEN 0 ELSE 1 END')->latest('debut_le')->limit(50)->get()
                ->map(fn (Annonce $a) => $a->resume() + [
                    'etat' => $a->etat(),
                    'debutLe' => $a->debut_le->toIso8601String(),
                    'finLe' => $a->fin_le?->toIso8601String(),
                    'organisationIds' => $a->organisation_ids ?? [],
                    'organisations' => $a->organisation_ids ? collect($a->organisation_ids)->map(fn ($id) => $noms[$id] ?? '?')->values() : null,
                    'roles' => $a->roles ?? [],
                    'dansLaCloche' => $a->dans_la_cloche,
                    'diffuseeLe' => $a->diffusee_le?->toIso8601String(),
                    'fermetures' => AnnonceFermee::where('annonce_id', $a->id)->count(),
                ]),
            'organisations' => $organisations,
            'roles' => self::ROLES,
        ]);
    }

    public function store(Request $requete, DiffusionAnnonces $diffusion): RedirectResponse
    {
        $annonce = Annonce::create($this->valider($requete) + ['cree_par' => $requete->user()->id]);
        JournalAudit::consigner('annonce_publiee', $requete->user(), apres: ['titre' => $annonce->titre, 'debut_le' => $annonce->debut_le->toDateTimeString()]);

        $envoyes = $diffusion->diffuser($annonce);

        return back()->with('succes', match (true) {
            $annonce->etat() === 'programmee' => "Annonce programmée pour le {$annonce->debut_le->format('d/m/Y à H\hi')}.".($annonce->dans_la_cloche ? ' Elle sera aussi envoyée dans la cloche à ce moment-là.' : ''),
            $envoyes > 0 => "Annonce publiée et envoyée dans la cloche de {$envoyes} utilisateur(s).",
            default => 'Annonce publiée sur le lanceur.',
        });
    }

    public function update(Request $requete, Annonce $annonce, DiffusionAnnonces $diffusion): RedirectResponse
    {
        $annonce->update($this->valider($requete));
        JournalAudit::consigner('annonce_modifiee', $requete->user(), apres: ['titre' => $annonce->titre]);
        // Déjà diffusée : pas de second envoi ; sinon (ex. programmée, ou case cochée après coup) elle part à son heure
        $diffusion->diffuser($annonce);

        return back()->with('succes', 'Annonce mise à jour.');
    }

    public function retirer(Request $requete, Annonce $annonce): RedirectResponse
    {
        $annonce->update(['retiree_le' => now()]);
        JournalAudit::consigner('annonce_retiree', $requete->user(), apres: ['titre' => $annonce->titre]);

        return back()->with('succes', 'Annonce retirée du lanceur.');
    }

    private function valider(Request $requete): array
    {
        $donnees = $requete->validate([
            'titre' => ['required', 'string', 'min:5', 'max:150'],
            'texte' => ['required', 'string', 'min:10', 'max:1000'],
            'niveau' => ['required', Rule::in(Annonce::NIVEAUX)],
            'lien' => ['nullable', 'string', 'max:255', 'regex:#^(/(?!/)\S*|https://\S+)$#'],
            'libelle_lien' => ['nullable', 'required_with:lien', 'string', 'max:60'],
            'debut_le' => ['required', 'date'],
            'fin_le' => ['nullable', 'date', 'after:debut_le'],
            'organisation_ids' => ['nullable', 'array'],
            'organisation_ids.*' => ['integer', 'exists:organisations,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => [Rule::in(self::ROLES)],
            'dans_la_cloche' => ['boolean'],
        ], [
            'lien.regex' => 'Lien : une page du portail (ex. /abonnements) ou une adresse https.',
            'libelle_lien.required_with' => 'Indiquez le texte du lien (ex. « En savoir plus »).',
            'fin_le.after' => 'La fin doit être après le début.',
        ]);

        return [
            'titre' => $donnees['titre'],
            'texte' => $donnees['texte'],
            'niveau' => $donnees['niveau'],
            'lien' => $donnees['lien'] ?? null,
            'libelle_lien' => isset($donnees['lien']) ? $donnees['libelle_lien'] : null,
            'debut_le' => Carbon::parse($donnees['debut_le']),
            'fin_le' => isset($donnees['fin_le']) ? Carbon::parse($donnees['fin_le']) : null,
            // Liste vide = tout le monde
            'organisation_ids' => ! empty($donnees['organisation_ids']) ? array_map('intval', $donnees['organisation_ids']) : null,
            'roles' => ! empty($donnees['roles']) ? array_values($donnees['roles']) : null,
            'dans_la_cloche' => (bool) ($donnees['dans_la_cloche'] ?? false),
        ];
    }
}
