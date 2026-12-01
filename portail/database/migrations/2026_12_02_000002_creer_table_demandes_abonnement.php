<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Demandes d'évolution d'abonnement envoyées par un client (F-34), traitées par l'éditeur. */
    public function up(): void
    {
        Schema::create('demandes_abonnement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('type', 30)->comment('renouvellement, ajout_outil, changement_offre, utilisateurs_supplementaires');
            $table->foreignId('outil_id')->nullable()->constrained('outils')->nullOnDelete();
            $table->foreignId('offre_id')->nullable()->constrained('offres')->nullOnDelete();
            $table->unsignedInteger('nombre_utilisateurs')->nullable();
            $table->text('message')->nullable();
            $table->string('statut', 20)->default('nouvelle')->comment('nouvelle, en_cours, traitee, refusee');
            $table->foreignId('traitee_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['organisation_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_abonnement');
    }
};
