<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Adresse de réception et secret de signature des webhooks, par outil (F-73)
        Schema::table('outils', function (Blueprint $table) {
            $table->string('url_webhook')->nullable()->after('url_sante');
            $table->text('secret_webhook')->nullable()->after('url_webhook')->comment('chiffré (cast encrypted)');
        });

        // Suivi de chaque envoi : statut, tentatives, dernière réponse
        Schema::create('envois_webhooks', function (Blueprint $table) {
            $table->id();
            $table->uuid('identifiant')->unique()->comment('transmis à l\'outil : sert à ignorer les doublons');
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->string('evenement', 50);
            $table->json('donnees_json');
            $table->string('cle_unicite')->nullable()->unique()->comment('évite d\'envoyer deux fois un même événement (ex. expiration d\'un abonnement)');
            $table->string('statut', 20)->default('en_attente')->comment('en_attente, livre, abandonne');
            $table->unsignedSmallInteger('tentatives')->default(0);
            $table->unsignedSmallInteger('dernier_code_http')->nullable();
            $table->text('derniere_erreur')->nullable();
            $table->timestamp('livre_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['statut', 'cree_le']);
            $table->index(['outil_id', 'evenement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envois_webhooks');
        Schema::table('outils', function (Blueprint $table) {
            $table->dropColumn(['url_webhook', 'secret_webhook']);
        });
    }
};
