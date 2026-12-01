<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offres', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nom', 80);
            $table->unsignedBigInteger('prix_mensuel')->comment('Ariary HT');
            $table->string('cycle_facturation', 10)->default('mensuel')->comment('mensuel, annuel');
            $table->unsignedInteger('max_utilisateurs')->nullable();
            $table->boolean('est_active')->default(true);
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
        });

        // Outils inclus dans chaque offre
        Schema::create('offre_outils', function (Blueprint $table) {
            $table->foreignId('offre_id')->constrained('offres')->cascadeOnDelete();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();

            $table->primary(['offre_id', 'outil_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offre_outils');
        Schema::dropIfExists('offres');
    }
};
