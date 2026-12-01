<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogue des outils de la plateforme
        Schema::create('outils', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique()->comment('ex. recouvrement');
            $table->string('sigle', 4)->comment('initiales affichées dans l\'icône, ex. RC');
            $table->string('nom', 80);
            $table->string('description');
            $table->text('presentation')->nullable()->comment('texte de la fiche « outil non souscrit »');
            $table->unsignedBigInteger('prix_indicatif')->nullable()->comment('Ariary HT par mois');
            $table->string('url');
            $table->string('couleur', 7)->comment('#RRGGBB');
            $table->string('icone')->nullable();
            $table->json('roles_json')->comment('rôles disponibles dans l\'outil');
            $table->string('client_oidc_id', 80)->nullable()->comment('client Keycloak associé');
            $table->string('url_sante')->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->string('statut', 20)->default('actif')->comment('actif, beta, bientot, maintenance, inactif');
            $table->timestamp('cree_le')->nullable();
            $table->timestamp('modifie_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outils');
    }
};
