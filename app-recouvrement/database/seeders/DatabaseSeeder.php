<?php

namespace Database\Seeders;

use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Données de démonstration pour IMF Fanilo (comptes de test du portail : hery administrateur, rado agent).
 * Rado est enregistré « en attente » par son e-mail : ses dossiers lui reviennent à sa première connexion.
 * Relançable : les dossiers de démonstration (prêts DEMO-…) sont recréés à chaque fois.
 */
class DatabaseSeeder extends Seeder
{
    private const ORGANISATION = 'imf-fanilo';

    public function run(): void
    {
        DB::transaction(function () {
            $anciens = Dossier::where('organisation', self::ORGANISATION)->where('numero_pret', 'like', 'DEMO-%');
            Debiteur::whereIn('id', (clone $anciens)->pluck('debiteur_id'))->get()->each(function (Debiteur $d) {
                $d->dossiers()->delete();
                $d->delete();
            });

            $rado = Agent::firstOrCreate(
                ['organisation' => self::ORGANISATION, 'email' => 'rado@exemple.mg'],
                ['identifiant' => Agent::PREFIXE_EN_ATTENTE.'rado@exemple.mg', 'nom' => 'Rado Andriana', 'agence' => 'Siège', 'role' => 'agent'],
            );

            $noms = ['RAKOTO Jean', 'RASOA Marie', 'RANDRIA Paul', 'RAVAO Hanta', 'ANDRIAMAHEFA Toky', 'RAZAFY Lova', 'RABE Nirina',
                'RAHARISON Fidy', 'RAKOTONIRINA Mamy', 'RAZANAMALALA Voahirana', 'RANDRIANARISOA Tiana', 'RAMAROSON Haja',
                'RASOLOFO Ny Aina', 'RAJAONARISON Feno', 'RAKOTOARISOA Hery', 'RAZAFINDRAKOTO Soa', 'ANDRIANJAKA Mialy',
                'RATSIMBAZAFY Kanto', 'RAFALIMANANA Zo', 'RAKOTOMALALA Bako', 'ROBSON Eric', 'RANAIVO Fara', 'RAZAKA Onja', 'RABEMANANJARA Tojo'];
            $produits = ['Crédit commerce', 'Crédit agricole', 'Crédit habitat', 'Crédit scolaire'];
            $retards = [8, 15, 22, 29, 35, 42, 50, 58, 64, 71, 80, 88, 95, 110, 130, 150, 170, 190, 220, 260, 300, 12, 47, 99];

            foreach ($noms as $i => $nom) {
                $montant = [180000, 245000, 320000, 410000, 527000, 650000, 890000, 1250000][$i % 8];
                $capital = (int) round($montant * 0.8, -3);
                $interets = (int) round($montant * 0.15, -3);
                $agence = $i % 3 === 2 ? 'Agence Antsirabe' : 'Siège';
                $pourRado = $agence === 'Siège' && $i % 2 === 0;

                $debiteur = Debiteur::create([
                    'organisation' => self::ORGANISATION,
                    'numero_client' => sprintf('DEMO-CL-%03d', $i + 1),
                    'nom' => $nom,
                    'telephone' => sprintf('03%d %02d %03d %02d', [2, 3, 4][$i % 3], 10 + $i, 100 + $i * 7, 10 + $i),
                    'adresse' => ['Analakely', 'Ambohipo', 'Isotry', 'Antsirabe centre', 'Ivato', 'Ankorondrano'][$i % 6],
                ]);
                $dossier = Dossier::create([
                    'organisation' => self::ORGANISATION,
                    'debiteur_id' => $debiteur->id,
                    'numero_pret' => sprintf('DEMO-PR-%04d', $i + 1),
                    'agence' => $agence,
                    'produit' => $produits[$i % 4],
                    'date_deblocage' => now()->subMonths(8 + $i % 10)->toDateString(),
                    'montant_prete' => $montant * 6,
                    'capital_restant_du' => $montant * 3,
                    'impaye_capital' => $capital,
                    'impaye_interets' => $interets,
                    'impaye_penalites' => $montant - $capital - $interets,
                    'montant_impaye' => $montant,
                    'date_premier_impaye' => now()->subDays($retards[$i])->toDateString(),
                    'origine' => $i === 23 ? Dossier::ORIGINE_MANUELLE : Dossier::ORIGINE_IMPORT,
                    'agent_identifiant' => $pourRado ? $rado->identifiant : null,
                    'agent_nom' => $pourRado ? $rado->nom : null,
                    'cree_par_nom' => 'Hery Rakoto',
                    'derniere_action_le' => $i % 4 === 0 ? now()->subDays($i % 9 + 1) : null,
                ]);
                if ($pourRado) {
                    Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $rado->identifiant, 'agent_nom' => $rado->nom, 'par_nom' => 'Hery Rakoto']);
                }

                if ($i % 4 === 0) {
                    $relance = Relance::create([
                        'dossier_id' => $dossier->id, 'type' => ['appel', 'visite'][$i % 2], 'resultat' => $i % 8 === 0 ? 'promesse' : 'injoignable',
                        'commentaire' => $i % 8 === 0 ? 'Le client attend la récolte, paiera en deux fois.' : 'Pas de réponse, rappeler en fin de journée.',
                        'auteur_identifiant' => 'demo', 'auteur_nom' => 'Hery Rakoto', 'cree_le' => now()->subDays($i % 9 + 1),
                    ]);
                    if ($i % 8 === 0) {
                        Promesse::create(['dossier_id' => $dossier->id, 'relance_id' => $relance->id, 'montant' => (int) round($montant / 2, -3),
                            'echeance' => now()->addDays(7 + $i)->toDateString()]);
                    }
                }
                // Promesses pour l'écran « Promesses » et la file du jour : une pour aujourd'hui, une rompue, une tenue
                if (in_array($i, [2, 6, 10], true)) {
                    $relance = Relance::create([
                        'dossier_id' => $dossier->id, 'type' => 'appel', 'resultat' => 'promesse', 'commentaire' => 'Promet de payer après la paie.',
                        'auteur_identifiant' => 'demo', 'auteur_nom' => 'Rado Andriana', 'cree_le' => now()->subDays(12),
                    ]);
                    [$echeance, $statut, $paye] = match ($i) {
                        2 => [now(), Promesse::EN_COURS, 0],
                        6 => [now()->subDays(8), Promesse::ROMPUE, 0],
                        default => [now()->subDays(5), Promesse::TENUE, 100000],
                    };
                    Promesse::create(['dossier_id' => $dossier->id, 'relance_id' => $relance->id, 'montant' => 100000, 'echeance' => $echeance->toDateString(),
                        'statut' => $statut, 'montant_paye' => $paye, 'statut_le' => $statut === Promesse::EN_COURS ? null : now()->subDays(4),
                        'cree_le' => now()->subDays(12)]);
                }
                if ($i % 5 === 1) {
                    Paiement::create(['dossier_id' => $dossier->id, 'montant' => 50000, 'date_paiement' => now()->subDays(3)->toDateString(),
                        'moyen' => 'mvola', 'reference' => 'MP'.(240000 + $i), 'source' => 'manuel',
                        'imputation' => ['impaye_penalites' => 0, 'impaye_interets' => 0, 'impaye_capital' => 0, 'montant_impaye' => 0],
                        'auteur_identifiant' => 'demo', 'auteur_nom' => 'Hery Rakoto']);
                }
            }
        });
    }
}
