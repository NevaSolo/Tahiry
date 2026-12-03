<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Aide en ligne (F-42) : FAQ et guides, avec version malgache facultative de chaque article. */
    public function up(): void
    {
        Schema::create('articles_aide', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('categorie', 30)->comment('premiers_pas, compte, utilisateurs, abonnement, outils');
            $table->foreignId('outil_id')->nullable()->constrained('outils')->nullOnDelete();
            $table->string('titre', 150);
            $table->string('resume', 300);
            $table->text('contenu')->comment('Markdown simple');
            $table->string('titre_mg', 150)->nullable();
            $table->string('resume_mg', 300)->nullable();
            $table->text('contenu_mg')->nullable();
            $table->boolean('publie')->default(false);
            $table->unsignedSmallInteger('ordre')->default(100);
            $table->unsignedInteger('vues')->default(0);
            $table->foreignId('cree_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['publie', 'categorie', 'ordre']);
        });

        Schema::create('votes_articles_aide', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles_aide')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->boolean('utile');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->unique(['article_id', 'utilisateur_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes_articles_aide');
        Schema::dropIfExists('articles_aide');
    }
};
