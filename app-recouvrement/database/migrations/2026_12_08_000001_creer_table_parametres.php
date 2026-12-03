<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lot 4 : paramètres de chaque organisation (tranches, tolérance, escalade, modèles de lettres, échéanciers).
// Une ligne par paramètre modifié ; un paramètre absent prend la valeur par défaut (config/recouvrement.php).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->string('cle', 60);
            $table->json('valeur');
            $table->string('modifie_par_identifiant', 64)->nullable();
            $table->string('modifie_par_nom')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->unique(['organisation', 'cle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
    }
};
