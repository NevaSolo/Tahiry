<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abonnements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('offre_id')->constrained('offres')->restrictOnDelete();
            $table->date('debut_le');
            $table->date('fin_le');
            $table->unsignedSmallInteger('jours_grace')->default(7);
            $table->unsignedInteger('max_utilisateurs')->nullable()->comment('si différent de l\'offre');
            $table->string('statut', 20)->default('actif')->comment('actif, suspendu, expire, annule');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['organisation_id', 'statut', 'fin_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abonnements');
    }
};
