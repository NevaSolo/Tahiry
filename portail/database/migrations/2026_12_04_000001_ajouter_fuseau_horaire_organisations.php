<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Profil de l'organisation (F-20) : fuseau horaire, transmis aux outils. */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('fuseau_horaire', 40)->default('Indian/Antananarivo')->after('chemin_logo');
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('fuseau_horaire');
        });
    }
};
