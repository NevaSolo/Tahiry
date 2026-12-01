<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utilisateurs', function (Blueprint $table) {
            $table->id();
            // Identifiant « sub » de Keycloak, renseigné à la première connexion (rapprochement par e-mail)
            $table->uuid('identifiant_keycloak')->nullable()->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('agence_id')->nullable()->constrained('agences')->nullOnDelete();
            $table->string('prenom', 100);
            $table->string('nom', 100);
            $table->string('email')->unique();
            $table->string('telephone', 30)->nullable();
            $table->string('role_portail', 30)->default('utilisateur')
                ->comment('super_admin, admin_organisation, facturation, utilisateur');
            $table->string('langue', 5)->default('fr');
            $table->string('statut', 20)->default('actif')->comment('actif, invite, desactive');
            $table->timestamp('derniere_connexion_le')->nullable();
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();

            $table->index(['organisation_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('utilisateurs');
    }
};
