<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demandes de démonstration envoyées depuis la fiche d'un outil non souscrit (F-12, F-64)
        Schema::create('demandes_demo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->string('statut', 20)->default('nouvelle')->comment('nouvelle, contactee, demo_faite, gagnee, perdue');
            $table->foreignId('assignee_a')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['statut', 'cree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_demo');
    }
};
