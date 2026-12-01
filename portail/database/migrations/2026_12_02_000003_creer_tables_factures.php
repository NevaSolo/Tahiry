<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Numérotation continue et sans trou, par année (FAC-2026-0001…)
        Schema::create('compteurs_factures', function (Blueprint $table) {
            $table->unsignedSmallInteger('annee')->primary();
            $table->unsignedInteger('dernier_numero')->default(0);
        });

        /*
         * Factures (F-32). Une facture émise ne change plus : les coordonnées de l'éditeur et du client,
         * les lignes et les montants sont figés à l'émission. Seuls le statut et le paiement évoluent ;
         * une erreur se corrige par une annulation, jamais par une suppression.
         */
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique()->comment('FAC-AAAA-NNNN');
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('abonnement_id')->nullable()->constrained('abonnements')->nullOnDelete();
            $table->date('periode_debut');
            $table->date('periode_fin');
            $table->json('lignes_json');
            $table->unsignedBigInteger('montant_ht')->comment('Ariary');
            $table->decimal('taux_tva', 5, 2);
            $table->unsignedBigInteger('montant_tva')->comment('Ariary');
            $table->unsignedBigInteger('montant_ttc')->comment('Ariary');
            $table->json('editeur_json')->comment('coordonnées de l\'éditeur à la date d\'émission');
            $table->json('client_json')->comment('coordonnées du client à la date d\'émission');
            $table->date('emise_le');
            $table->date('echeance_le');
            $table->string('statut', 20)->default('en_attente')->comment('en_attente, payee, annulee');
            $table->date('payee_le')->nullable();
            $table->string('moyen_paiement', 20)->nullable()->comment('virement, mvola, orange_money, especes, cheque');
            $table->string('reference_paiement', 100)->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['organisation_id', 'emise_le']);
            $table->index(['statut', 'echeance_le']);
            $table->index(['abonnement_id', 'periode_debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factures');
        Schema::dropIfExists('compteurs_factures');
    }
};
