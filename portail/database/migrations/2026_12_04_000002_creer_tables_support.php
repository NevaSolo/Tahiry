<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Assistance (F-41) : demandes des utilisateurs et fil d'échange avec l'équipe Tahiry. */
    public function up(): void
    {
        Schema::create('tickets_support', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->foreignId('outil_id')->nullable()->constrained('outils')->nullOnDelete();
            $table->string('categorie', 30)->comment('connexion, outil, utilisateurs, facturation, suggestion, autre');
            $table->string('sujet', 150);
            $table->boolean('bloquant')->default(false)->comment('le problème empêche de travailler');
            $table->string('statut', 20)->default('ouvert')->comment('ouvert (attend l\'équipe), en_cours, attente_client, resolu');
            $table->foreignId('assignee_a')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('dernier_message_le')->nullable();
            $table->timestamp('resolu_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['organisation_id', 'statut']);
            $table->index(['statut', 'dernier_message_le']);
        });

        Schema::create('messages_support', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets_support')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->boolean('de_l_equipe')->default(false);
            $table->boolean('interne')->default(false)->comment('note de l\'équipe, jamais montrée au client');
            $table->text('corps');
            $table->string('chemin_piece')->nullable()->comment('stockage privé');
            $table->string('nom_piece')->nullable();
            $table->string('type_piece', 100)->nullable();
            $table->unsignedInteger('taille_piece')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['ticket_id', 'cree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_support');
        Schema::dropIfExists('tickets_support');
    }
};
