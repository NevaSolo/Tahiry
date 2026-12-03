<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArticleAide;
use App\Models\JournalAudit;
use App\Models\Outil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rédaction de l'aide en ligne (F-42) par l'équipe Tahiry. */
class AideController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Aide/Index', [
            'articles' => ArticleAide::with('outil:id,nom')->withCount([
                'votes as votes_utiles' => fn ($q) => $q->where('utile', true),
                'votes as votes_inutiles' => fn ($q) => $q->where('utile', false),
            ])->orderBy('categorie')->orderBy('ordre')->orderBy('titre')->get()
                ->map(fn (ArticleAide $a) => [
                    'id' => $a->id, 'slug' => $a->slug, 'categorie' => $a->categorie, 'outilId' => $a->outil_id, 'outil' => $a->outil?->nom,
                    'titre' => $a->titre, 'resume' => $a->resume, 'contenu' => $a->contenu,
                    'titreMg' => $a->titre_mg, 'resumeMg' => $a->resume_mg, 'contenuMg' => $a->contenu_mg,
                    'publie' => $a->publie, 'ordre' => $a->ordre, 'vues' => $a->vues,
                    'votesUtiles' => $a->votes_utiles, 'votesInutiles' => $a->votes_inutiles,
                    'modifieLe' => $a->modifie_le?->toIso8601String(),
                ]),
            'categories' => ArticleAide::CATEGORIES,
            'outils' => Outil::where('statut', '!=', 'inactif')->orderBy('ordre')->get(['id', 'nom']),
        ]);
    }

    public function store(Request $requete): RedirectResponse
    {
        $donnees = $this->valider($requete);
        $article = ArticleAide::create($donnees + ['slug' => $this->slugLibre($donnees['titre']), 'cree_par' => $requete->user()->id]);
        JournalAudit::consigner('article_aide_cree', $requete->user(), apres: ['titre' => $article->titre]);

        return back()->with('succes', $article->publie ? "Article « {$article->titre} » publié." : "Brouillon « {$article->titre} » enregistré (non visible des clients).");
    }

    public function update(Request $requete, ArticleAide $article): RedirectResponse
    {
        $article->update($this->valider($requete));
        JournalAudit::consigner('article_aide_modifie', $requete->user(), apres: ['titre' => $article->titre, 'publie' => $article->publie]);

        return back()->with('succes', "Article « {$article->titre} » enregistré.");
    }

    public function destroy(Request $requete, ArticleAide $article): RedirectResponse
    {
        $article->delete();
        JournalAudit::consigner('article_aide_supprime', $requete->user(), apres: ['titre' => $article->titre]);

        return back()->with('succes', "Article « {$article->titre} » supprimé.");
    }

    /** Aperçu du Markdown, rendu exactement comme pour les clients. */
    public function apercu(Request $requete): JsonResponse
    {
        $markdown = $requete->validate(['contenu' => ['nullable', 'string', 'max:30000']])['contenu'] ?? '';

        return response()->json(['html' => ArticleAide::versHtml($markdown)]);
    }

    private function valider(Request $requete): array
    {
        $donnees = $requete->validate([
            'categorie' => ['required', Rule::in(array_keys(ArticleAide::CATEGORIES))],
            'outil_id' => ['nullable', 'integer', 'exists:outils,id'],
            'titre' => ['required', 'string', 'min:5', 'max:150'],
            'resume' => ['required', 'string', 'min:10', 'max:300'],
            'contenu' => ['required', 'string', 'min:20', 'max:30000'],
            'titre_mg' => ['nullable', 'string', 'max:150', 'required_with:contenu_mg'],
            'resume_mg' => ['nullable', 'string', 'max:300'],
            'contenu_mg' => ['nullable', 'string', 'max:30000', 'required_with:titre_mg'],
            'publie' => ['boolean'],
            'ordre' => ['required', 'integer', 'min:0', 'max:999'],
        ], [
            'titre_mg.required_with' => 'Donnez aussi le titre malgache.',
            'contenu_mg.required_with' => 'Rédigez aussi le contenu malgache (ou videz le titre malgache).',
        ]);

        return array_map(fn ($v) => $v === '' ? null : $v, $donnees) + ['publie' => false];
    }

    private function slugLibre(string $titre): string
    {
        $base = Str::slug($titre) ?: 'article';
        $slug = Str::limit($base, 100, '');
        $n = 2;
        while (ArticleAide::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 95, '')."-{$n}";
            $n++;
        }

        return $slug;
    }
}
