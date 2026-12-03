<?php

namespace Tests\Feature;

use App\Models\ArticleAide;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Models\VoteArticleAide;
use Database\Seeders\AideSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Aide en ligne (F-42). */
class AideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class, AideSeeder::class]);
        Queue::fake();
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + [
            'categorie' => 'compte', 'outil_id' => null, 'titre' => 'Changer de mot de passe', 'resume' => 'Choisir un nouveau mot de passe depuis Sécurité du compte.',
            'contenu' => "Menu du compte › **Sécurité du compte** › Changer le mot de passe.\n\n- au moins 10 caractères", 'titre_mg' => '', 'resume_mg' => '', 'contenu_mg' => '',
            'ordre' => 50, 'publie' => true,
        ];
    }

    public function test_liste_des_articles_publies_pour_tous(): void
    {
        ArticleAide::create($this->donnees(['slug' => 'brouillon-secret', 'titre' => 'Brouillon interne', 'publie' => false]));

        $this->actingAs($this->u('rado'))->get('/aide')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Aide/Index')
                ->has('articles', ArticleAide::where('publie', true)->count())
                ->where('articles', fn ($a) => ! collect($a)->contains('slug', 'brouillon-secret'))
                ->where('articles.0.recherche', fn ($r) => str_contains($r, 'Choisir mon mot de passe')));

        $this->actingAs($this->u('rado'))->get('/aide/brouillon-secret')->assertNotFound();
    }

    public function test_article_rendu_sans_html_dangereux_et_compte_les_lectures(): void
    {
        $article = ArticleAide::create($this->donnees([
            'slug' => 'piege', 'contenu' => "## Titre\n\n<script>alert(1)</script>\n\n[clic](javascript:alert(2)) et [support](/support)",
        ]));

        $reponse = $this->actingAs($this->u('rado'))->get('/aide/piege')->assertOk();
        $html = $reponse->viewData('page')['props']['article']['html'];

        $this->assertStringContainsString('<h2>Titre</h2>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="/support"', $html);
        $this->assertSame(1, $article->refresh()->vues);
    }

    public function test_version_malgache_si_elle_existe(): void
    {
        $article = ArticleAide::create($this->donnees(['slug' => 'traduit', 'titre_mg' => 'Hanova teny miafina', 'contenu_mg' => 'Ao amin’ny **Fiarovana ny kaonty**.']));
        $rado = $this->u('rado');
        $rado->update(['langue' => 'mg']);

        $this->actingAs($rado)->get('/aide/traduit')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('article.titre', 'Hanova teny miafina')
            ->where('article.enFrancais', false)
            ->where('article.html', fn ($h) => str_contains($h, '<strong>Fiarovana ny kaonty</strong>')));

        // Sans traduction : le français, avec la mention
        $this->actingAs($rado)->get('/aide/premiere-connexion')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('article.titre', 'Se connecter pour la première fois')->where('article.enFrancais', true));

        $article->update(['titre_mg' => null, 'contenu_mg' => null]);
        $this->actingAs($this->u('hery'))->get('/aide/traduit')->assertInertia(fn (AssertableInertia $p) => $p->where('article.titre', 'Changer de mot de passe'));
    }

    public function test_vote_une_fois_par_personne(): void
    {
        $article = ArticleAide::where('slug', 'premiere-connexion')->firstOrFail();

        $this->actingAs($this->u('rado'))->post('/aide/premiere-connexion/vote', ['utile' => false])->assertSessionHas('succes');
        $this->actingAs($this->u('rado'))->post('/aide/premiere-connexion/vote', ['utile' => true]);
        $this->actingAs($this->u('hery'))->post('/aide/premiere-connexion/vote', ['utile' => true]);

        $this->assertSame(2, VoteArticleAide::where('article_id', $article->id)->count());
        $this->assertSame(2, VoteArticleAide::where('article_id', $article->id)->where('utile', true)->count());
        $this->actingAs($this->u('rado'))->get('/aide/premiere-connexion')->assertInertia(fn (AssertableInertia $p) => $p->where('monVote', true));
    }

    public function test_le_support_propose_les_articles(): void
    {
        $this->actingAs($this->u('rado'))->get('/support')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('articles', fn ($a) => collect($a)->contains('slug', 'double-authentification')));
    }

    public function test_redaction_dans_le_back_office(): void
    {
        $this->actingAs($this->u('hery'))->get('/admin/aide')->assertForbidden();
        $this->actingAs($this->u('hery'))->post('/admin/aide', $this->donnees())->assertForbidden();

        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/aide', $this->donnees())->assertSessionHasNoErrors()->assertSessionHas('succes', fn ($m) => str_contains($m, 'publié'));
        $article = ArticleAide::where('titre', 'Changer de mot de passe')->firstOrFail();
        $this->assertSame('changer-de-mot-de-passe', $article->slug);

        // Même titre : adresse unique
        $this->actingAs($admin)->post('/admin/aide', $this->donnees(['publie' => false]));
        $this->assertTrue(ArticleAide::where('slug', 'changer-de-mot-de-passe-2')->where('publie', false)->exists());

        $this->actingAs($admin)->patch("/admin/aide/{$article->id}", $this->donnees(['titre' => 'Changer son mot de passe', 'titre_mg' => 'Hanova', 'contenu_mg' => '']))
            ->assertSessionHasErrors('contenu_mg');
        $this->actingAs($admin)->patch("/admin/aide/{$article->id}", $this->donnees(['titre' => 'Changer son mot de passe']))->assertSessionHasNoErrors();
        $this->assertSame('changer-de-mot-de-passe', $article->refresh()->slug, 'L’adresse ne change pas avec le titre');

        $this->actingAs($admin)->postJson('/admin/aide/apercu', ['contenu' => '**gras** <img src=x onerror=alert(1)>'])
            ->assertOk()->assertJsonPath('html', fn ($h) => str_contains($h, '<strong>gras</strong>') && ! str_contains($h, 'onerror'));

        $this->actingAs($admin)->delete("/admin/aide/{$article->id}")->assertSessionHas('succes');
        $this->assertModelMissing($article);
        $this->assertTrue(JournalAudit::where('action', 'article_aide_supprime')->exists());

        $this->actingAs($admin)->get('/admin/aide')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Aide/Index')->has('articles'));
    }

    public function test_le_contenu_de_depart_n_ecrase_pas_les_modifications(): void
    {
        ArticleAide::where('slug', 'premiere-connexion')->update(['titre' => 'Titre revu par l’équipe']);

        $this->seed(AideSeeder::class);
        $this->assertSame('Titre revu par l’équipe', ArticleAide::where('slug', 'premiere-connexion')->value('titre'));
    }
}
