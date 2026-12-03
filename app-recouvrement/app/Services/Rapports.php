<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\EtatDossier;
use App\Models\Import;
use App\Models\Lettre;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rapports de performance (lot 3, cahier des charges section 4.7, maquette 11), dans la portée de la personne :
 * administrateur et lecture, toute l'organisation (ou une agence choisie) ; superviseur, son agence.
 *
 * Sur la période choisie :
 * - récupéré : paiements non annulés (saisis ou constatés à l'import) + impayé des prêts sortis de l'état des impayés
 *   (même définition que le tableau de bord) ;
 * - relances et lettres : comptées pour la personne qui les a faites (le travail de chacun) ;
 * - récupéré, promesses et portefeuille : comptés pour l'agent responsable du dossier (les résultats de son portefeuille) ;
 * - promesses : celles dont le sort a été fixé dans la période ; une promesse tenue en partie compte pour moitié.
 * Le PAR suit les imports validés : impayé des dossiers importés en retard de plus de 30 (ou 90) jours ÷ impayé total.
 */
class Rapports
{
    /** Nombre d'imports affichés dans l'évolution du PAR. */
    public const IMPORTS_PAR = 12;

    public function calculer(Contexte $contexte, CarbonImmutable $du, CarbonImmutable $au, ?string $agence = null): array
    {
        $debut = $du->startOfDay();
        $fin = $au->endOfDay();
        $portee = fn (): Builder => $contexte->dossiers()->when($agence, fn (Builder $q) => $q->where('dossiers.agence', $agence));
        $ids = fn () => $portee()->select('dossiers.id');

        $aujourdhui = CarbonImmutable::today();
        $seuil30 = $aujourdhui->subDays(30)->toDateString();
        $seuil90 = $aujourdhui->subDays(90)->toDateString();

        // Portefeuille aujourd'hui (dossiers en cours), par agent et par agence
        $portefeuille = fn (string $colonne) => $portee()->where('dossiers.statut', Dossier::EN_COURS)
            ->selectRaw("dossiers.{$colonne} AS cle, COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant")
            ->selectRaw('COALESCE(SUM(CASE WHEN date_premier_impaye < ? THEN montant_impaye ELSE 0 END), 0) AS plus30', [$seuil30])
            ->selectRaw('COALESCE(SUM(CASE WHEN date_premier_impaye < ? THEN montant_impaye ELSE 0 END), 0) AS plus90', [$seuil90])
            ->groupBy("dossiers.{$colonne}")->get()->keyBy(fn ($l) => (string) $l->cle);

        // Paiements de la période (date du paiement), rattachés au dossier
        $paiements = fn (string $colonne) => Paiement::query()->join('dossiers', 'dossiers.id', '=', 'paiements.dossier_id')
            ->whereIn('paiements.dossier_id', $ids())->whereNull('paiements.annule_le')
            // Date stockée avec ou sans heure selon la base : bornes [début, lendemain de la fin[
            ->where('paiements.date_paiement', '>=', $debut->toDateString())->where('paiements.date_paiement', '<', $au->addDay()->toDateString())
            ->selectRaw("dossiers.{$colonne} AS cle, COUNT(*) AS nombre, COALESCE(SUM(paiements.montant), 0) AS montant")
            ->groupBy("dossiers.{$colonne}")->get()->keyBy(fn ($l) => (string) $l->cle);

        // Prêts sortis de l'état des impayés dans la période
        $sortis = fn (string $colonne) => $portee()->where('dossiers.statut', Dossier::REGULARISE)->where('dossiers.avec_echeancier', false)->whereBetween('regularise_le', [$debut, $fin])
            ->selectRaw("dossiers.{$colonne} AS cle, COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant")
            ->groupBy("dossiers.{$colonne}")->get()->keyBy(fn ($l) => (string) $l->cle);

        // Relances et lettres : par auteur, et par agence du dossier
        $actions = fn (string $classe, string $table, string $cle) => $classe::query()->join('dossiers', 'dossiers.id', '=', "{$table}.dossier_id")
            ->whereIn("{$table}.dossier_id", $ids())->whereBetween("{$table}.cree_le", [$debut, $fin])
            ->selectRaw("{$cle} AS cle, COUNT(*) AS nombre")->groupBy($cle)->pluck('nombre', 'cle');

        // Promesses dont le sort a été fixé dans la période
        $promesses = fn (string $colonne) => Promesse::query()->join('dossiers', 'dossiers.id', '=', 'promesses.dossier_id')
            ->whereIn('promesses.dossier_id', $ids())->whereBetween('promesses.statut_le', [$debut, $fin])
            ->whereIn('promesses.statut', [Promesse::TENUE, Promesse::TENUE_PARTIE, Promesse::ROMPUE])
            ->selectRaw("dossiers.{$colonne} AS cle, promesses.statut, COUNT(*) AS nombre")
            ->groupBy("dossiers.{$colonne}", 'promesses.statut')->get()
            ->groupBy(fn ($l) => (string) $l->cle)->map(fn ($lignes) => $lignes->pluck('nombre', 'statut'));

        $parAgent = $this->lignes(
            $portefeuille('agent_identifiant'), $paiements('agent_identifiant'), $sortis('agent_identifiant'),
            $actions(Relance::class, 'relances', 'relances.auteur_identifiant'), $actions(Lettre::class, 'lettres', 'lettres.auteur_identifiant'),
            $promesses('agent_identifiant'),
        );
        $noms = $this->noms($contexte, array_keys($parAgent));
        foreach ($parAgent as $cle => &$ligne) {
            $ligne['nom'] = $cle === '' ? 'Non affectés' : ($noms[$cle] ?? 'Personne inconnue');
            $ligne['identifiant'] = $cle === '' ? null : $cle;
        }
        unset($ligne);

        $parAgence = $this->lignes(
            $portefeuille('agence'), $paiements('agence'), $sortis('agence'),
            $actions(Relance::class, 'relances', 'dossiers.agence'), $actions(Lettre::class, 'lettres', 'dossiers.agence'),
            $promesses('agence'),
        );
        foreach ($parAgence as $cle => &$ligne) {
            $ligne['nom'] = $cle === '' ? 'Sans agence' : $cle;
        }
        unset($ligne);

        $tri = fn (array $a, array $b) => [$b['recupere'], $b['montant']] <=> [$a['recupere'], $a['montant']];
        uasort($parAgent, $tri);
        uasort($parAgence, $tri);

        return [
            'du' => $du, 'au' => $au, 'agence' => $agence,
            'total' => $this->total($parAgence),
            'parAgent' => array_values($parAgent),
            'parAgence' => array_values($parAgence),
            'evolutionPar' => $this->evolutionPar($contexte, $ids, $fin),
        ];
    }

    /** Assemble une ligne par clé (agent ou agence) à partir des différents comptages. */
    private function lignes($portefeuille, $paiements, $sortis, $relances, $lettres, $promesses): array
    {
        $cles = collect([$portefeuille->keys(), $paiements->keys(), $sortis->keys(), $relances->keys(), $lettres->keys(), $promesses->keys()])
            ->flatten()->map(fn ($c) => (string) $c)->unique();

        $lignes = [];
        foreach ($cles as $cle) {
            $p = $portefeuille[$cle] ?? null;
            $bilan = $promesses[$cle] ?? collect();
            $tenues = (int) ($bilan[Promesse::TENUE] ?? 0);
            $partielles = (int) ($bilan[Promesse::TENUE_PARTIE] ?? 0);
            $rompues = (int) ($bilan[Promesse::ROMPUE] ?? 0);
            $montant = (int) ($p->montant ?? 0);

            $lignes[$cle] = [
                'nombre' => (int) ($p->nombre ?? 0),
                'montant' => $montant,
                'plus30' => (int) ($p->plus30 ?? 0),
                'plus90' => (int) ($p->plus90 ?? 0),
                'par30' => $montant > 0 ? round($p->plus30 / $montant * 100, 1) : null,
                'par90' => $montant > 0 ? round($p->plus90 / $montant * 100, 1) : null,
                'paiements' => (int) ($paiements[$cle]->montant ?? 0),
                'nombrePaiements' => (int) ($paiements[$cle]->nombre ?? 0),
                'sortis' => (int) ($sortis[$cle]->montant ?? 0),
                'nombreSortis' => (int) ($sortis[$cle]->nombre ?? 0),
                'recupere' => (int) ($paiements[$cle]->montant ?? 0) + (int) ($sortis[$cle]->montant ?? 0),
                'relances' => (int) ($relances[$cle] ?? 0),
                'lettres' => (int) ($lettres[$cle] ?? 0),
                'tenues' => $tenues, 'partielles' => $partielles, 'rompues' => $rompues,
                'taux' => self::taux($tenues, $partielles, $rompues),
            ];
        }

        return $lignes;
    }

    /** Totaux de la portée : somme des lignes par agence (chaque dossier a une seule agence). */
    private function total(array $parAgence): array
    {
        $total = [];
        foreach (['nombre', 'montant', 'plus30', 'plus90', 'paiements', 'nombrePaiements', 'sortis', 'nombreSortis', 'recupere', 'relances', 'lettres', 'tenues', 'partielles', 'rompues'] as $champ) {
            $total[$champ] = array_sum(array_column($parAgence, $champ));
        }
        $total['par30'] = $total['montant'] > 0 ? round($total['plus30'] / $total['montant'] * 100, 1) : null;
        $total['par90'] = $total['montant'] > 0 ? round($total['plus90'] / $total['montant'] * 100, 1) : null;
        $total['taux'] = self::taux($total['tenues'], $total['partielles'], $total['rompues']);

        return $total;
    }

    /** PAR 30 et PAR 90 à chaque import validé (les 12 derniers jusqu'à la fin de la période), dossiers de la portée. */
    private function evolutionPar(Contexte $contexte, \Closure $ids, CarbonImmutable $fin): array
    {
        $imports = Import::where('organisation', $contexte->organisation)->where('statut', Import::VALIDE)
            ->where('valide_le', '<=', $fin)->latest('valide_le')->latest('id')->limit(self::IMPORTS_PAR)->get()->reverse()->values();
        if ($imports->isEmpty()) {
            return [];
        }

        $etats = EtatDossier::query()->whereIn('import_id', $imports->pluck('id'))->whereIn('dossier_id', $ids())
            ->selectRaw('import_id, COUNT(*) AS nombre, COALESCE(SUM(montant_impaye), 0) AS montant')
            ->selectRaw('COALESCE(SUM(CASE WHEN jours_retard > 30 THEN montant_impaye ELSE 0 END), 0) AS plus30')
            ->selectRaw('COALESCE(SUM(CASE WHEN jours_retard > 90 THEN montant_impaye ELSE 0 END), 0) AS plus90')
            ->groupBy('import_id')->get()->keyBy('import_id');

        return $imports->map(function (Import $import) use ($etats) {
            $e = $etats[$import->id] ?? null;
            $montant = (int) ($e->montant ?? 0);

            return [
                'le' => $import->valide_le,
                'fichier' => $import->nom_fichier,
                'nombre' => (int) ($e->nombre ?? 0),
                'montant' => $montant,
                'plus30' => (int) ($e->plus30 ?? 0),
                'plus90' => (int) ($e->plus90 ?? 0),
                'par30' => $montant > 0 ? round($e->plus30 / $montant * 100, 1) : null,
                'par90' => $montant > 0 ? round($e->plus90 / $montant * 100, 1) : null,
            ];
        })->all();
    }

    /** Noms des personnes (table des agents, sinon le dernier nom vu sur un dossier, une relance ou une lettre). */
    private function noms(Contexte $contexte, array $identifiants): array
    {
        $identifiants = array_values(array_filter($identifiants, fn ($i) => $i !== ''));
        if (! $identifiants) {
            return [];
        }

        $noms = Agent::where('organisation', $contexte->organisation)->whereIn('identifiant', $identifiants)->pluck('nom', 'identifiant')->all();
        $manquants = array_diff($identifiants, array_keys($noms));
        if ($manquants) {
            $noms += Dossier::where('organisation', $contexte->organisation)->whereIn('agent_identifiant', $manquants)->whereNotNull('agent_nom')->pluck('agent_nom', 'agent_identifiant')->all();
            $manquants = array_diff($manquants, array_keys($noms));
        }
        if ($manquants) {
            $noms += Relance::whereIn('auteur_identifiant', $manquants)->pluck('auteur_nom', 'auteur_identifiant')->all();
            $noms += Lettre::where('organisation', $contexte->organisation)->whereIn('auteur_identifiant', $manquants)->pluck('auteur_nom', 'auteur_identifiant')->all();
        }

        return $noms;
    }

    private static function taux(int $tenues, int $partielles, int $rompues): ?int
    {
        $echues = $tenues + $partielles + $rompues;

        return $echues > 0 ? (int) round(($tenues + $partielles / 2) / $echues * 100) : null;
    }
}
