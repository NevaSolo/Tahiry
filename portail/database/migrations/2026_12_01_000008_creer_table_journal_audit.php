<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal non modifiable : pas de colonne modifie_le
        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->string('action', 60)->comment('ex. connexion, ouverture_outil, role_modifie');
            $table->string('entite', 60)->nullable();
            $table->unsignedBigInteger('entite_id')->nullable();
            $table->json('avant_json')->nullable();
            $table->json('apres_json')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('navigateur')->nullable();
            $table->timestamp('cree_le')->useCurrent();

            $table->index(['organisation_id', 'cree_le']);
            $table->index(['utilisateur_id', 'cree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
    }
};
