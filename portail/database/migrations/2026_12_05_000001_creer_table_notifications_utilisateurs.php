<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Centre de notifications (F-40) : historique affiché sous la cloche du portail. */
    public function up(): void
    {
        Schema::create('notifications_utilisateurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('type', 30)->comment('echeance, facture, support, demande, invitation, equipe, maintenance, annonce');
            $table->string('titre', 160);
            $table->string('texte', 300)->nullable();
            $table->string('lien')->nullable()->comment('chemin interne du portail, ex. /support/12');
            $table->timestamp('lue_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['utilisateur_id', 'lue_le', 'cree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications_utilisateurs');
    }
};
