<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prêts gérés avec un échéancier (décision du 03/12/2026) : l'outil calcule les mensualités (durée, taux annuel,
 * intérêts dégressifs ou linéaires), impute les paiements, calcule les pénalités de retard et en déduit l'impayé.
 * Un tel prêt peut être « à jour » (aucune échéance en retard) : la date du premier impayé devient facultative.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->date('date_premier_impaye')->nullable()->change();
            $table->boolean('avec_echeancier')->default(false)->after('origine');
            $table->unsignedSmallInteger('duree_mois')->nullable()->after('avec_echeancier');
            $table->decimal('taux_annuel', 7, 3)->nullable()->after('duree_mois');        // % par an
            $table->string('methode_interets', 10)->nullable()->after('taux_annuel');      // degressif, lineaire
            $table->date('date_premiere_echeance')->nullable()->after('methode_interets');
            $table->unsignedBigInteger('mensualite')->nullable()->after('date_premiere_echeance');
            $table->decimal('taux_penalite', 7, 3)->nullable()->after('mensualite');      // % par mois de retard
        });

        Schema::create('echeances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('date_echeance');
            $table->unsignedBigInteger('capital');
            $table->unsignedBigInteger('interet');
            $table->unsignedBigInteger('montant');
            $table->unsignedBigInteger('capital_restant'); // après cette échéance
            // Recalculés à chaque paiement, annulation et chaque matin (App\Services\ServiceEcheancier)
            $table->unsignedBigInteger('paye_capital')->default(0);
            $table->unsignedBigInteger('paye_interet')->default(0);
            $table->unsignedBigInteger('penalite')->default(0);
            $table->unsignedBigInteger('paye_penalite')->default(0);
            $table->date('soldee_le')->nullable();

            $table->unique(['dossier_id', 'numero']);
            $table->index(['dossier_id', 'date_echeance']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('echeances');
        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropColumn(['avec_echeancier', 'duree_mois', 'taux_annuel', 'methode_interets', 'date_premiere_echeance', 'mensualite', 'taux_penalite']);
        });
    }
};
