<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Article d'aide (table articles_aide, F-42).
 * Version malgache facultative : affichée à qui a choisi le malgache, sinon le texte français.
 */
class ArticleAide extends Model
{
    use HorodatageFrancais;

    public const CATEGORIES = [
        'premiers_pas' => 'Premiers pas',
        'compte' => 'Mon compte et la sécurité',
        'utilisateurs' => 'Utilisateurs et accès',
        'abonnement' => 'Abonnement et factures',
        'outils' => 'Utiliser les outils',
    ];

    protected $table = 'articles_aide';

    protected $fillable = [
        'slug', 'categorie', 'outil_id', 'titre', 'resume', 'contenu', 'titre_mg', 'resume_mg', 'contenu_mg',
        'publie', 'ordre', 'vues', 'cree_par',
    ];

    protected function casts(): array
    {
        return ['publie' => 'boolean', 'ordre' => 'integer', 'vues' => 'integer'];
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(VoteArticleAide::class, 'article_id');
    }

    /** Texte dans la langue demandée (malgache s'il est rédigé, sinon français). */
    public function enLangue(string $champ, string $langue): string
    {
        $traduit = $langue === 'mg' ? $this->getAttribute("{$champ}_mg") : null;

        return filled($traduit) ? $traduit : (string) $this->getAttribute($champ);
    }

    /** Markdown sûr : HTML brut retiré, liens javascript: refusés. */
    public static function versHtml(string $markdown): string
    {
        return (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** Texte brut pour la recherche (sans balises Markdown), raccourci. */
    public static function texteBrut(string $markdown, int $longueur = 1500): string
    {
        $texte = preg_replace(['/`{1,3}/', '/!?\[([^\]]*)\]\([^)]*\)/', '/[#>*_|~-]+/', '/\s+/'], ['', '$1', ' ', ' '], $markdown);

        return Str::limit(trim((string) $texte), $longueur, '');
    }
}
