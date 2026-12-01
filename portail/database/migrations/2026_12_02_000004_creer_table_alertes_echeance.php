<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Alertes d'échéance envoyées (F-31) : une seule par abonnement et par palier (30, 7 ou 1 jour). */
    public function up(): void
    {
        Schema::create('alertes_echeance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('abonnement_id')->constrained('abonnements')->cascadeOnDelete();
            $table->unsignedSmallInteger('palier')->comment('30, 7 ou 1 jour avant la fin');
            $table->smallInteger('jours_restants')->comment('jours restants réels au moment de l\'envoi (rattrapage possible)');
            $table->unsignedSmallInteger('destinataires');
            $table->timestamp('envoyee_le')->useCurrent();

            $table->unique(['abonnement_id', 'palier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertes_echeance');
    }
};
