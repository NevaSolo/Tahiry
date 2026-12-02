<?php

namespace Database\Seeders;

use App\Models\Offre;
use App\Models\Outil;
use Illuminate\Database\Seeder;

/**
 * Catalogue de la plateforme : outils et offres commerciales.
 * Idempotent : peut être relancé sans créer de doublons (mise à jour par code).
 */
class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $outils = [
            [
                'code' => 'recouvrement', 'sigle' => 'RC', 'nom' => 'Recouvrement', 'couleur' => '#ea580c',
                'description' => 'Relances, promesses et suivi des impayés',
                'presentation' => 'Priorisez les impayés, relancez vos clients par SMS et suivez les promesses de paiement de chaque gestionnaire.',
                'prix_indicatif' => 600000, 'url' => 'http://localhost:8101', 'url_sante' => 'http://localhost:8101/up', 'client_oidc_id' => 'app-recouvrement',
                'roles_json' => ['administrateur', 'superviseur', 'agent', 'lecture'], 'ordre' => 1, 'statut' => 'actif',
            ],
            [
                'code' => 'credit', 'sigle' => 'AC', 'nom' => 'Analyse crédit IA', 'couleur' => '#2563eb',
                'description' => "Dossiers et ratios analysés par l'IA",
                'presentation' => "Collectez les pièces des dossiers de crédit et obtenez en quelques minutes les ratios et une note de synthèse rédigée par l'IA.",
                'prix_indicatif' => 800000, 'url' => 'http://localhost:8102', 'client_oidc_id' => 'app-credit',
                'roles_json' => ['administrateur', 'analyste', 'comite', 'lecture'], 'ordre' => 2, 'statut' => 'bientot',
            ],
            [
                'code' => 'rapprochement', 'sigle' => 'RB', 'nom' => 'Rapprochement', 'couleur' => '#0891b2',
                'description' => 'Relevés bancaires multi-banques',
                'presentation' => 'Importez les relevés de toutes vos banques et rapprochez-les automatiquement de vos factures et paiements.',
                'prix_indicatif' => 300000, 'url' => 'http://localhost:8103', 'client_oidc_id' => 'app-rapprochement',
                'roles_json' => ['administrateur', 'comptable', 'lecture'], 'ordre' => 3, 'statut' => 'bientot',
            ],
            [
                'code' => 'kyc', 'sigle' => 'KY', 'nom' => 'Conformité KYC', 'couleur' => '#7c3aed',
                'description' => 'Identité et listes de sanctions',
                'presentation' => "Vérifiez l'identité de vos clients et contrôlez-les automatiquement contre les listes de sanctions, sans quitter Tahiry.",
                'prix_indicatif' => 400000, 'url' => 'http://localhost:8104', 'client_oidc_id' => 'app-kyc',
                'roles_json' => ['administrateur', 'conformite', 'agent', 'lecture'], 'ordre' => 4, 'statut' => 'bientot',
            ],
            [
                'code' => 'reclamations', 'sigle' => 'RL', 'nom' => 'Réclamations', 'couleur' => '#ca8a04',
                'description' => 'Tickets clients et délais de traitement',
                'presentation' => 'Enregistrez les réclamations de vos clients, suivez les délais de traitement et produisez les statistiques demandées.',
                'prix_indicatif' => 250000, 'url' => 'http://localhost:8105', 'client_oidc_id' => 'app-reclamations',
                'roles_json' => ['administrateur', 'agent', 'lecture'], 'ordre' => 5, 'statut' => 'bientot',
            ],
            [
                'code' => 'paie', 'sigle' => 'PK', 'nom' => 'Paie Karama', 'couleur' => '#16a34a',
                'description' => 'Paie conforme IRSA, CNaPS, OSTIE',
                'presentation' => 'Calculez la paie selon la législation malgache, éditez les bulletins et les états de déclaration en quelques clics.',
                'prix_indicatif' => 150000, 'url' => 'http://localhost:8106', 'client_oidc_id' => 'app-paie',
                'roles_json' => ['administrateur', 'gestionnaire_paie', 'lecture'], 'ordre' => 6, 'statut' => 'bientot',
            ],
            [
                'code' => 'saisie', 'sigle' => 'SK', 'nom' => 'Saisie IA Kaonty', 'couleur' => '#db2777',
                'description' => 'Saisie comptable automatique des pièces',
                'presentation' => "Photographiez les factures : l'IA en extrait les montants et propose les écritures selon le PCG 2005.",
                'prix_indicatif' => 250000, 'url' => 'http://localhost:8107', 'client_oidc_id' => 'app-saisie',
                'roles_json' => ['administrateur', 'comptable', 'lecture'], 'ordre' => 7, 'statut' => 'bientot',
            ],
        ];

        foreach ($outils as $outil) {
            Outil::updateOrCreate(['code' => $outil['code']], $outil);
        }

        $offres = [
            [
                'code' => 'pack-institution', 'nom' => 'Pack Institution', 'prix_mensuel' => 1800000,
                'max_utilisateurs' => 25, 'outils' => ['recouvrement', 'credit', 'rapprochement'],
            ],
            [
                'code' => 'pack-entreprise', 'nom' => 'Pack Entreprise', 'prix_mensuel' => 450000,
                'max_utilisateurs' => 10, 'outils' => ['rapprochement', 'paie', 'saisie'],
            ],
            [
                'code' => 'recouvrement-seul', 'nom' => 'Recouvrement', 'prix_mensuel' => 600000,
                'max_utilisateurs' => 10, 'outils' => ['recouvrement'],
            ],
        ];

        foreach ($offres as $donnees) {
            $codesOutils = $donnees['outils'];
            unset($donnees['outils']);

            $offre = Offre::updateOrCreate(
                ['code' => $donnees['code']],
                $donnees + ['cycle_facturation' => 'mensuel', 'est_active' => true],
            );
            $offre->outils()->sync(Outil::whereIn('code', $codesOutils)->pluck('id'));
        }
    }
}
