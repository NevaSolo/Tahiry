<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Favoris et ordre personnel des outils dans le lanceur (F-13). */
    public function up(): void
    {
        Schema::create('preferences_outils', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->boolean('epingle')->default(false);
            $table->unsignedSmallInteger('position')->nullable()->comment('ordre choisi par l\'utilisateur ; null = ordre du catalogue');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
            $table->unique(['utilisateur_id', 'outil_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preferences_outils');
    }
};
