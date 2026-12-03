<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 2 du recouvrement : suivi des promesses, photos d'identité et pièces jointes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Statuts : en_cours, tenue, tenue_partie, rompue, remplacee (une nouvelle promesse prend la suite)
        Schema::table('promesses', function (Blueprint $table) {
            $table->unsignedBigInteger('montant_paye')->default(0)->after('echeance');
            $table->timestamp('statut_le')->nullable()->after('statut'); // date du passage à tenue / rompue
            $table->index(['statut', 'echeance']);
        });

        // Fichiers privés (disque local, jamais de lien public), ouverts seulement par qui voit le dossier
        Schema::create('pieces', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->foreignId('debiteur_id')->constrained('debiteurs')->cascadeOnDelete();
            $table->foreignId('dossier_id')->nullable()->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('relance_id')->nullable()->constrained('relances')->nullOnDelete();
            $table->foreignId('paiement_id')->nullable()->constrained('paiements')->nullOnDelete();
            $table->string('type', 20); // photo_identite, cin_recto, cin_verso, contrat, garantie, visite, recu, courrier, autre
            $table->string('nom');      // nom d'origine du fichier
            $table->string('mime', 60);
            $table->unsignedInteger('taille');
            $table->string('chemin')->nullable();    // vidé à la suppression (le fichier est effacé)
            $table->string('miniature')->nullable(); // aperçu JPEG des images
            $table->string('auteur_identifiant', 64);
            $table->string('auteur_nom');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('supprime_le')->nullable();
            $table->string('supprime_par_nom')->nullable();
            $table->string('motif_suppression')->nullable();

            $table->index(['debiteur_id', 'type']);
        });

        // Loi n° 2014-038 : chaque ouverture et chaque téléchargement d'une pièce est journalisé
        Schema::create('consultations_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piece_id')->constrained('pieces')->cascadeOnDelete();
            $table->string('identifiant', 64);
            $table->string('nom');
            $table->string('action', 16); // ouverture, telechargement
            $table->timestamp('cree_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations_pieces');
        Schema::dropIfExists('pieces');
        Schema::table('promesses', function (Blueprint $table) {
            $table->dropIndex(['statut', 'echeance']);
            $table->dropColumn(['montant_paye', 'statut_le']);
        });
    }
};
