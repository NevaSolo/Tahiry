<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Suivi des demandes par l'équipe Tahiry (F-64) : prise en charge, note interne, réponse au client, date de clôture. */
    public function up(): void
    {
        Schema::table('demandes_demo', function (Blueprint $table) {
            $table->text('note_interne')->nullable()->after('assignee_a')->comment('visible de l\'équipe Tahiry uniquement');
            $table->timestamp('traitee_le')->nullable()->after('note_interne');
        });

        Schema::table('demandes_abonnement', function (Blueprint $table) {
            $table->foreignId('assignee_a')->nullable()->after('statut')->constrained('utilisateurs')->nullOnDelete();
            $table->text('note_interne')->nullable()->after('assignee_a')->comment('visible de l\'équipe Tahiry uniquement');
            $table->text('reponse')->nullable()->after('note_interne')->comment('réponse affichée au client et envoyée par e-mail');
            $table->timestamp('traitee_le')->nullable()->after('traitee_par');
        });
    }

    public function down(): void
    {
        Schema::table('demandes_abonnement', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assignee_a');
            $table->dropColumn(['note_interne', 'reponse', 'traitee_le']);
        });

        Schema::table('demandes_demo', function (Blueprint $table) {
            $table->dropColumn(['note_interne', 'traitee_le']);
        });
    }
};
