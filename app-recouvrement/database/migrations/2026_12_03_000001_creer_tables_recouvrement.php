<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du recouvrement (cahier des charges Recouvrement, lot 1).
 *
 * Une seule base pour toutes les organisations clientes : chaque ligne porte le code de son organisation
 * (`organisation`, ex. « imf-fanilo ») et toutes les requêtes filtrent dessus.
 * Les personnes n'ont pas de table d'utilisateurs : elles sont identifiées par leur identifiant Keycloak et leur nom.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Personnes vues dans l'outil (mises à jour à chaque visite) : affectation des dossiers, colonne « agent » de l'import
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->string('identifiant', 64);
            $table->string('nom');
            $table->string('email')->nullable();
            $table->string('agence')->nullable();
            $table->string('role', 20)->nullable();
            $table->timestamp('vu_le')->nullable();

            $table->unique(['organisation', 'identifiant']);
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60)->index();
            $table->string('nom_fichier');
            $table->string('statut', 12)->default('apercu'); // apercu, valide, annule
            $table->string('auteur_identifiant', 64);
            $table->string('auteur_nom');
            $table->unsignedInteger('lignes_total')->default(0);
            $table->unsignedInteger('lignes_erreur')->default(0);
            $table->json('resume')->nullable();     // compteurs : crees, mis_a_jour, regularises, paiements_constates…
            $table->longText('lignes')->nullable(); // lignes valides analysées (JSON), vidé après validation
            $table->json('erreurs')->nullable();    // [{ligne, numero_pret, message}]
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('valide_le')->nullable();
        });

        Schema::create('debiteurs', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->string('numero_client', 40);
            $table->string('nom');
            $table->string('telephone', 40)->nullable();
            $table->string('adresse')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->unique(['organisation', 'numero_client']);
            $table->index(['organisation', 'nom']);
        });

        Schema::create('dossiers', function (Blueprint $table) {
            $table->id();
            $table->string('organisation', 60);
            $table->foreignId('debiteur_id')->constrained('debiteurs');
            $table->string('numero_pret', 40);
            $table->string('agence');
            $table->string('produit')->nullable();
            $table->date('date_deblocage')->nullable();
            $table->unsignedBigInteger('montant_prete')->nullable();
            $table->unsignedBigInteger('capital_restant_du')->nullable();
            // Impayé en Ariary (entiers) : total = capital + intérêts + pénalités
            $table->unsignedBigInteger('impaye_capital')->default(0);
            $table->unsignedBigInteger('impaye_interets')->default(0);
            $table->unsignedBigInteger('impaye_penalites')->default(0);
            $table->unsignedBigInteger('montant_impaye')->default(0);
            $table->date('date_premier_impaye');
            $table->string('statut', 12)->default('en_cours'); // en_cours, regularise
            $table->string('origine', 8)->default('import');   // import, manuel
            $table->foreignId('import_id')->nullable()->constrained('imports')->nullOnDelete();
            $table->string('agent_identifiant', 64)->nullable();
            $table->string('agent_nom')->nullable();
            $table->string('cree_par_nom')->nullable();
            $table->timestamp('derniere_action_le')->nullable();
            $table->timestamp('regularise_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->unique(['organisation', 'numero_pret']);
            $table->index(['organisation', 'statut', 'agence']);
            $table->index(['organisation', 'agent_identifiant']);
        });

        // Situation du dossier à chaque import : évolution de l'impayé
        Schema::create('etats_dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('import_id')->nullable()->constrained('imports')->nullOnDelete();
            $table->unsignedBigInteger('montant_impaye');
            $table->unsignedInteger('jours_retard');
            $table->timestamp('cree_le')->nullable();
        });

        // Relances : jamais modifiées après coup (date et auteur automatiques)
        Schema::create('relances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->string('type', 12);     // appel, visite, sms, courrier, rdv
            $table->string('resultat', 12); // joint, injoignable, refus, promesse
            $table->text('commentaire')->nullable();
            $table->string('auteur_identifiant', 64);
            $table->string('auteur_nom');
            $table->timestamp('cree_le')->nullable();
        });

        // Promesses de paiement (lot 1 : enregistrées avec la relance ; suivi des échéances au lot 2)
        Schema::create('promesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('relance_id')->nullable()->constrained('relances')->nullOnDelete();
            $table->unsignedBigInteger('montant');
            $table->date('echeance');
            $table->string('statut', 12)->default('en_cours'); // en_cours, tenue, non_tenue
            $table->timestamp('cree_le')->nullable();
        });

        // Paiements : jamais supprimés, une annulation motivée les neutralise
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->unsignedBigInteger('montant');
            $table->date('date_paiement');
            $table->string('moyen', 16)->nullable(); // especes, mvola, orange_money, airtel_money, virement, cheque
            $table->string('reference', 60)->nullable();
            $table->string('source', 8)->default('manuel'); // manuel, import (« paiement constaté »)
            $table->foreignId('import_id')->nullable()->constrained('imports')->nullOnDelete();
            $table->json('imputation')->nullable(); // part prise sur pénalités, intérêts, capital (rétablie si annulation)
            $table->string('auteur_identifiant', 64)->nullable();
            $table->string('auteur_nom')->nullable();
            $table->timestamp('annule_le')->nullable();
            $table->string('annule_par_nom')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->timestamp('cree_le')->nullable();
        });

        // Journal des modifications d'un dossier (ancienne et nouvelle valeur)
        Schema::create('modifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->string('champ', 40);
            $table->text('ancienne_valeur')->nullable();
            $table->text('nouvelle_valeur')->nullable();
            $table->string('auteur_nom');
            $table->timestamp('cree_le')->nullable();
        });

        Schema::create('affectations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->string('agent_identifiant', 64)->nullable();
            $table->string('agent_nom')->nullable();
            $table->string('par_nom');
            $table->timestamp('cree_le')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['affectations', 'modifications', 'paiements', 'promesses', 'relances', 'etats_dossiers', 'dossiers', 'debiteurs', 'imports', 'agents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
