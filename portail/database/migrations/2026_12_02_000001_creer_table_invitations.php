<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invitations (F-21). L'invité existe déjà dans « utilisateurs » (statut « invite ») et dans Keycloak ;
     * cette table suit l'envoi, l'expiration et l'acceptation. Le lien lui-même est un jeton Keycloak.
     */
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            // Mis à null si l'invitation est annulée (le compte « invité » est alors supprimé) : l'historique reste
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->foreignId('invite_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('email');
            $table->unsignedSmallInteger('nombre_envois')->default(1);
            $table->timestamp('envoyee_le')->nullable();
            $table->timestamp('expire_le');
            $table->timestamp('acceptee_le')->nullable();
            $table->timestamp('annulee_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['organisation_id', 'acceptee_le', 'annulee_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
