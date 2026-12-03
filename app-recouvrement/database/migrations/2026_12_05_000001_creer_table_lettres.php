<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lettres de relance imprimées (lot 3) : trace non modifiable, montants figés au moment de l'impression. */
    public function up(): void
    {
        Schema::create('lettres', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60)->index();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->string('modele', 20); // relance_1, relance_2, mise_en_demeure
            $table->string('reference', 30)->unique(); // LR-2026-00042, imprimée sur la lettre
            $table->uuid('lot')->nullable()->index(); // lettres imprimées ensemble (un seul PDF)
            $table->unsignedBigInteger('montant_impaye');
            $table->unsignedInteger('jours_retard');
            $table->string('auteur_identifiant', 64);
            $table->string('auteur_nom');
            $table->timestamp('cree_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lettres');
    }
};
