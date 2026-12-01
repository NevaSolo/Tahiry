<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            // Identique au groupe Keycloak /organisations/<code>, transmis dans le jeton
            $table->string('code', 60)->unique();
            $table->string('nom');
            $table->string('type', 20)->comment('editeur, imf, banque, pme, cabinet, ecole');
            $table->string('nif', 30)->nullable();
            $table->string('stat', 30)->nullable();
            $table->string('adresse')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('chemin_logo')->nullable();
            $table->string('statut', 20)->default('actif')->comment('actif, suspendu');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisations');
    }
};
