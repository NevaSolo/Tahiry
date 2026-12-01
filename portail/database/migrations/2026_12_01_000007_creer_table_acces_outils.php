<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accès d'un utilisateur à un outil, avec son rôle dans cet outil
        Schema::create('acces_outils', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('outil_id')->constrained('outils')->cascadeOnDelete();
            $table->string('role', 40);
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->primary(['utilisateur_id', 'outil_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acces_outils');
    }
};
