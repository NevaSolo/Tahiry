<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;

/** Réponse à « Cet article vous a-t-il aidé ? » (table votes_articles_aide, F-42). Une par personne et par article. */
class VoteArticleAide extends Model
{
    use HorodatageFrancais;

    protected $table = 'votes_articles_aide';

    protected $fillable = ['article_id', 'utilisateur_id', 'utile'];

    protected function casts(): array
    {
        return ['utile' => 'boolean'];
    }
}
