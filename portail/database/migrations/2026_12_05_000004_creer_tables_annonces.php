<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Annonces publiées par l'équipe Tahiry sur le lanceur (F-15). */
    public function up(): void
    {
        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 150);
            $table->string('texte', 1000);
            $table->string('niveau', 20)->default('information')->comment('information, nouveaute, important');
            $table->string('lien')->nullable()->comment('chemin du portail (/abonnements) ou adresse https');
            $table->string('libelle_lien', 60)->nullable();
            $table->timestamp('debut_le');
            $table->timestamp('fin_le')->nullable()->comment('null : jusqu\'au retrait');
            $table->json('organisation_ids')->nullable()->comment('null : toutes les organisations');
            $table->json('roles')->nullable()->comment('rôles portail visés ; null : tous');
            $table->boolean('dans_la_cloche')->default(false);
            $table->timestamp('diffusee_le')->nullable()->comment('envoi dans la cloche effectué');
            $table->foreignId('cree_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('retiree_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['debut_le', 'fin_le']);
        });

        Schema::create('annonces_fermees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annonce_id')->constrained('annonces')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->unique(['annonce_id', 'utilisateur_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonces_fermees');
        Schema::dropIfExists('annonces');
    }
};
