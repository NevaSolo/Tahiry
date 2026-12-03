<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Récapitulatif des échéances envoyé chaque matin aux agents : une ligne par agent et par jour (jamais deux envois). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recapitulatifs_envoyes', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->string('identifiant', 64);
            $table->string('email');
            $table->date('jour');
            $table->unsignedInteger('aujourdhui')->default(0);
            $table->unsignedInteger('a_venir')->default(0);
            $table->unsignedInteger('en_retard')->default(0);
            $table->timestamp('envoye_le')->nullable();

            $table->unique(['organisation', 'identifiant', 'jour']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recapitulatifs_envoyes');
    }
};
