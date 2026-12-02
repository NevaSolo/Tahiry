<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** État des outils (F-14) : contrôle de santé, incidents, maintenances planifiées. */
    public function up(): void
    {
        Schema::create('etats_outils', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outil_id')->unique()->constrained('outils')->cascadeOnDelete();
            $table->string('etat', 20)->default('inconnu')->comment('en_ligne, hors_ligne, inconnu');
            $table->unsignedSmallInteger('code_http')->nullable();
            $table->unsignedInteger('duree_ms')->nullable()->comment('temps de réponse du dernier contrôle');
            $table->string('erreur')->nullable();
            $table->unsignedSmallInteger('echecs_consecutifs')->default(0);
            $table->timestamp('verifie_le')->nullable();
            $table->timestamp('depuis_le')->nullable()->comment('début de l\'état actuel');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
        });

        Schema::create('incidents_outils', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->timestamp('debut_le');
            $table->timestamp('fin_le')->nullable()->comment('null : incident en cours');
            $table->string('cause')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['outil_id', 'debut_le']);
        });

        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->timestamp('debut_le');
            $table->timestamp('fin_le');
            $table->string('message', 500)->comment('affiché aux utilisateurs');
            $table->foreignId('cree_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('annulee_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->index(['outil_id', 'fin_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
        Schema::dropIfExists('incidents_outils');
        Schema::dropIfExists('etats_outils');
    }
};
