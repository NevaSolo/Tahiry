<?php

namespace App\Http\Controllers;

use App\Models\ArticleAide;
use App\Models\VoteArticleAide;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Aide en ligne (F-42) : FAQ et guides, recherche instantanée, « cet article vous a-t-il aidé ? ». */
class AideController extends Controller
{
    public function index(Request $requete): Response
    {
        return Inertia::render('Aide/Index', [
            'articles' => self::articlesPublies($requete->user()->langueEffective()),
            'categories' => ArticleAide::CATEGORIES,
        ]);
    }

    public function show(Request $requete, string $slug): Response
    {
        $article = ArticleAide::with('outil:id,nom,sigle,couleur')->where('slug', $slug)->where('publie', true)->firstOrFail();
        $langue = $requete->user()->langueEffective();
        $article->increment('vues');

        $voisins = ArticleAide::where('publie', true)->where('categorie', $article->categorie)->whereKeyNot($article->id)
            ->orderBy('ordre')->orderBy('titre')->limit(5)->get();

        return Inertia::render('Aide/Show', [
            'article' => [
                'slug' => $article->slug,
                'titre' => $article->enLangue('titre', $langue),
                'html' => ArticleAide::versHtml($article->enLangue('contenu', $langue)),
                'categorie' => $article->categorie,
                'outil' => $article->outil ? ['nom' => $article->outil->nom, 'sigle' => $article->outil->sigle, 'couleur' => $article->outil->couleur] : null,
                'modifieLe' => $article->modifie_le?->toIso8601String(),
                // Version malgache demandée mais pas encore rédigée : on le signale
                'enFrancais' => $langue === 'mg' && blank($article->contenu_mg),
            ],
            // Valeur brute de la base (0 / 1) convertie : null tant que la personne n'a pas répondu
            'monVote' => ($vote = VoteArticleAide::where('article_id', $article->id)->where('utilisateur_id', $requete->user()->id)->value('utile')) === null ? null : (bool) $vote,
            'voisins' => $voisins->map(fn (ArticleAide $a) => ['slug' => $a->slug, 'titre' => $a->enLangue('titre', $langue)])->values(),
            'categories' => ArticleAide::CATEGORIES,
        ]);
    }

    public function voter(Request $requete, string $slug): RedirectResponse
    {
        $article = ArticleAide::where('slug', $slug)->where('publie', true)->firstOrFail();
        $utile = $requete->validate(['utile' => ['required', 'boolean']])['utile'];

        VoteArticleAide::updateOrCreate(['article_id' => $article->id, 'utilisateur_id' => $requete->user()->id], ['utile' => (bool) $utile]);

        return back()->with('succes', __('Merci pour votre réponse.'));
    }

    /** Articles publiés, résumés pour la liste, la recherche et les suggestions du Support. */
    public static function articlesPublies(string $langue): array
    {
        return ArticleAide::with('outil:id,nom')->where('publie', true)->orderBy('ordre')->orderBy('titre')->get()
            ->map(fn (ArticleAide $a) => [
                'slug' => $a->slug,
                'titre' => $a->enLangue('titre', $langue),
                'resume' => $a->enLangue('resume', $langue),
                'categorie' => $a->categorie,
                'outil' => $a->outil?->nom,
                // Texte brut pour la recherche, dans les deux langues (on trouve l'article quelle que soit la langue tapée)
                'recherche' => ArticleAide::texteBrut($a->contenu).' '.ArticleAide::texteBrut((string) $a->contenu_mg, 800).' '.$a->titre.' '.$a->titre_mg,
            ])->values()->all();
    }
}
