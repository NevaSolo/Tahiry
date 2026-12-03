<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Import;
use App\Models\Paiement;
use App\Models\Promesse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indicateurs du tableau de bord (cahier des charges, section 4.1), dans la portée de la personne :
 * administrateur et lecture, toute l'organisation ; superviseur, son agence ; agent, ses dossiers.
 *
 * PAR (portefeuille à risque) : l'outil reçoit l'état des impayés, pas tout le portefeuille de prêts. Décision du
 * 03/12/2026 : le PAR est calculé sur l'impayé. PAR 30 = impayé des dossiers en retard de plus de 30 jours ÷ impayé
 * total des dossiers en cours (même calcul à 90 jours).
 */
class TableauDeBord
{
    public const SEUIL_SIGNALEMENT = 90;

    public function calculer(Contexte $contexte): array
    {
        $aujourdhui = CarbonImmutable::today();
        $debutMois = $aujourdhui->startOfMonth();
        $enCours = fn (): Builder => $contexte->dossiers()->where('dossiers.statut', Dossier::EN_COURS);

        $total = (clone $enCours())->selectRaw('COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant')->first();
        $montantTotal = (int) $total->montant;
        $plusDe = fn (int $jours): int => (int) (clone $enCours())->where('date_premier_impaye', '<', $aujourdhui->subDays($jours)->toDateString())->sum('montant_impaye');

        // Répartition par tranche de retard
        $tranches = [];
        foreach (Dossier::tranches() as $code => [$libelle, , , $couleur]) {
            $ligne = (clone $enCours())->tranche($code)->selectRaw('COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant')->first();
            $tranches[$code] = [
                'libelle' => $libelle, 'couleur' => $couleur, 'nombre' => (int) $ligne->nombre, 'montant' => (int) $ligne->montant,
                'part' => $montantTotal > 0 ? round($ligne->montant / $montantTotal * 100, 1) : 0.0,
            ];
        }

        // Récupéré ce mois : paiements (saisis ou constatés à l'import), et prêts sortis de l'état des impayés
        $idsPortee = $contexte->dossiers()->select('dossiers.id');
        $paiements = Paiement::whereIn('dossier_id', $idsPortee)->whereNull('annule_le')->where('date_paiement', '>=', $debutMois->toDateString());
        $sortis = $contexte->dossiers()->where('dossiers.statut', Dossier::REGULARISE)->where('dossiers.avec_echeancier', false)->where('regularise_le', '>=', $debutMois);

        // Promesses : celles du jour, en retard, et le bilan du mois (statut fixé ce mois-ci)
        $promesses = fn (): Builder => Promesse::whereIn('dossier_id', $idsPortee);
        $bilan = (clone $promesses())->where('statut_le', '>=', $debutMois)
            ->selectRaw('statut, COUNT(*) AS nombre')->groupBy('statut')->pluck('nombre', 'statut');
        $tenues = (int) ($bilan[Promesse::TENUE] ?? 0);
        $partielles = (int) ($bilan[Promesse::TENUE_PARTIE] ?? 0);
        $rompues = (int) ($bilan[Promesse::ROMPUE] ?? 0);
        $echues = $tenues + $partielles + $rompues;

        $dernierImport = Import::where('organisation', $contexte->organisation)->where('statut', Import::VALIDE)->latest('valide_le')->first();

        return [
            'encours' => ['nombre' => (int) $total->nombre, 'montant' => $montantTotal],
            'par30' => $montantTotal > 0 ? round($plusDe(30) / $montantTotal * 100, 1) : null,
            'par90' => $montantTotal > 0 ? round($plusDe(90) / $montantTotal * 100, 1) : null,
            'tranches' => $tranches,
            'recupere' => [
                'paiements' => (int) (clone $paiements)->sum('montant'),
                'nombrePaiements' => (clone $paiements)->count(),
                'sortis' => (int) (clone $sortis)->sum('montant_impaye'),
                'nombreSortis' => (clone $sortis)->count(),
            ],
            'promesses' => [
                'tenues' => $tenues, 'partielles' => $partielles, 'rompues' => $rompues,
                // Une promesse tenue en partie compte pour moitié
                'taux' => $echues > 0 ? (int) round(($tenues + $partielles / 2) / $echues * 100) : null,
            ],
            'aFaire' => array_filter([
                'promesses_jour' => (clone $promesses())->where('statut', Promesse::EN_COURS)->whereDate('echeance', $aujourdhui->toDateString())->count(),
                'promesses_retard' => (clone $promesses())->where('statut', Promesse::EN_COURS)->whereDate('echeance', '<', $aujourdhui->toDateString())->count(),
                'jamais_relances' => (clone $enCours())->whereDoesntHave('relances')->count(),
                'sans_action' => (clone $enCours())->where(fn ($q) => $q->whereNull('derniere_action_le')
                    ->orWhere('derniere_action_le', '<', CarbonImmutable::now()->subDays((int) $contexte->parametre('file_sans_action_jours'))))->count(),
                'non_affectes' => $contexte->peutAffecter() ? (clone $enCours())->whereNull('agent_identifiant')->count() : null,
                'echeances_jour' => ServiceEcheancier::organisationConcernee($contexte->organisation)
                    ? ServiceEcheancier::echeances($contexte, $aujourdhui, $aujourdhui)->count() : null,
                'echeances_semaine' => ServiceEcheancier::organisationConcernee($contexte->organisation)
                    ? ServiceEcheancier::echeances($contexte, $aujourdhui->addDay(), $aujourdhui->addDays(7))->count() : null,
                'a_signaler' => (clone $enCours())->where('date_premier_impaye', '<', $aujourdhui->subDays(self::SEUIL_SIGNALEMENT)->toDateString())->count(),
            ], fn ($n) => $n !== null),
            'parAgence' => $this->parAgence($contexte, $enCours),
            'dernierImport' => $dernierImport ? ['le' => $dernierImport->valide_le, 'fichier' => $dernierImport->nom_fichier] : null,
        ];
    }

    /** Une ligne par agence : utile à l'administrateur et au superviseur de plusieurs agences. */
    private function parAgence(Contexte $contexte, \Closure $enCours): array
    {
        if ($contexte->estAgent() || ($contexte->estSuperviseur() && $contexte->agence)) {
            return [];
        }

        $seuil30 = CarbonImmutable::today()->subDays(30)->toDateString();

        return (clone $enCours())
            ->selectRaw('agence, COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant')
            ->selectRaw('COALESCE(SUM(CASE WHEN date_premier_impaye < ? THEN montant_impaye ELSE 0 END), 0) AS plus30', [$seuil30])
            ->groupBy('agence')->orderByDesc('montant')->get()
            ->map(fn ($l) => [
                'agence' => $l->agence ?: 'Sans agence',
                'nombre' => (int) $l->nombre,
                'montant' => (int) $l->montant,
                'par30' => $l->montant > 0 ? round($l->plus30 / $l->montant * 100, 1) : 0.0,
            ])->all();
    }
}
