<?php

namespace Database\Seeders;

use App\Models\Abonnement;
use App\Models\Agence;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Données de démonstration, alignées sur les comptes de test Keycloak (auth/realms/tahiry-realm.json)
 * et sur les maquettes du cahier des charges. Développement uniquement.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $tahiry = Organisation::updateOrCreate(['code' => 'tahiry'], [
            'nom' => 'Tahiry (éditeur)', 'type' => 'editeur', 'email' => 'contact@tahiry.local', 'statut' => 'actif',
        ]);

        $fanilo = Organisation::updateOrCreate(['code' => 'imf-fanilo'], [
            'nom' => 'IMF Fanilo', 'type' => 'imf', 'nif' => '0000000000', 'stat' => '00000 00 0000 0 00000',
            'adresse' => 'Antananarivo', 'telephone' => '+261 20 00 000 00', 'email' => 'contact@exemple.mg',
            'statut' => 'actif',
        ]);

        $siege = Agence::updateOrCreate(['organisation_id' => $fanilo->id, 'nom' => 'Siège'], ['region' => 'Analamanga']);
        Agence::updateOrCreate(['organisation_id' => $fanilo->id, 'nom' => 'Agence Antsirabe'], ['region' => 'Vakinankaratra']);

        // Abonnement en cours, qui expire dans 23 jours (bandeau d'alerte de la maquette 2)
        Abonnement::updateOrCreate(
            ['organisation_id' => $fanilo->id, 'offre_id' => Offre::where('code', 'pack-institution')->value('id')],
            [
                'debut_le' => Carbon::today()->startOfYear(),
                'fin_le' => Carbon::today()->addDays(23),
                'jours_grace' => 7,
                'statut' => 'actif',
            ],
        );

        Utilisateur::updateOrCreate(['email' => 'admin@tahiry.local'], [
            'organisation_id' => $tahiry->id, 'prenom' => 'Super', 'nom' => 'Admin',
            'role_portail' => Utilisateur::ROLE_SUPER_ADMIN, 'statut' => 'actif',
        ]);

        $hery = Utilisateur::updateOrCreate(['email' => 'hery@exemple.mg'], [
            'organisation_id' => $fanilo->id, 'agence_id' => $siege->id, 'prenom' => 'Hery', 'nom' => 'Rakoto',
            'telephone' => '+261 34 00 000 01', 'role_portail' => Utilisateur::ROLE_ADMIN_ORGANISATION, 'statut' => 'actif',
        ]);

        $rado = Utilisateur::updateOrCreate(['email' => 'rado@exemple.mg'], [
            'organisation_id' => $fanilo->id, 'agence_id' => $siege->id, 'prenom' => 'Rado', 'nom' => 'Andriana',
            'telephone' => '+261 34 00 000 02', 'role_portail' => Utilisateur::ROLE_UTILISATEUR, 'statut' => 'actif',
        ]);

        $outil = fn (string $code) => Outil::where('code', $code)->value('id');

        $hery->outils()->sync([
            $outil('recouvrement') => ['role' => 'administrateur'],
            $outil('credit') => ['role' => 'administrateur'],
            $outil('rapprochement') => ['role' => 'administrateur'],
        ]);

        $rado->outils()->sync([
            $outil('recouvrement') => ['role' => 'agent'],
        ]);
    }
}
