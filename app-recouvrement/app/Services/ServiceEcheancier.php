<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Echeance;
use App\Models\Modification;
use App\Models\Paiement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Prêts gérés avec un échéancier (décisions du 03/12/2026).
 *
 * Calcul des mensualités, à partir du montant prêté, de la durée en mois et du taux d'intérêt ANNUEL (÷ 12 par mois) :
 * - dégressif : mensualité constante M = C × t ÷ (1 − (1 + t)^−n) ; chaque mois, intérêts = capital restant dû × t ;
 * - linéaire : intérêts totaux = C × taux annuel × n ÷ 12, répartis à parts égales, capital remboursé à parts égales.
 * Montants arrondis à l'Ariary ; la dernière échéance absorbe les écarts d'arrondi.
 *
 * Paiements : rejoués dans l'ordre des dates à chaque paiement, annulation et chaque matin. Chaque paiement règle
 * d'abord les échéances arrivées à terme, de la plus ancienne à la plus récente (pénalités, puis intérêts, puis
 * capital), puis les échéances suivantes par avance.
 *
 * Pénalités : taux du prêt en % par mois de retard, calculé au jour près (÷ 30) sur le capital et les intérêts restant
 * dus de chaque échéance en retard, à partir du lendemain de l'échéance (plus le délai de grâce éventuel).
 *
 * L'impayé du dossier (capital, intérêts, pénalités, date du premier impayé) se déduit des échéances en retard :
 * statut « en cours » s'il y en a, « à jour » sinon, « régularisé » (soldé) quand tout est payé.
 */
class ServiceEcheancier
{
    public function __construct(private readonly ServicePromesses $promesses) {}

    /**
     * Échéancier théorique (sans paiement).
     *
     * @return list<array{numero: int, date_echeance: string, capital: int, interet: int, montant: int, capital_restant: int}>
     */
    public static function calculer(int $montant, int $duree, float $tauxAnnuel, string $methode, CarbonImmutable $premiereEcheance): array
    {
        $t = $tauxAnnuel / 100 / 12;
        $restant = $montant;
        $lignes = [];

        if ($methode === 'lineaire') {
            $interetsTotaux = (int) round($montant * $tauxAnnuel / 100 * $duree / 12);
            $capitalMois = intdiv($montant, $duree);
            $interetMois = intdiv($interetsTotaux, $duree);
        } else {
            $mensualite = $t > 0 ? (int) round($montant * $t / (1 - (1 + $t) ** -$duree)) : (int) round($montant / $duree);
        }

        for ($k = 1; $k <= $duree; $k++) {
            $derniere = $k === $duree;
            if ($methode === 'lineaire') {
                $capital = $derniere ? $restant : $capitalMois;
                $interet = $derniere ? $interetsTotaux - $interetMois * ($duree - 1) : $interetMois;
            } else {
                $interet = (int) round($restant * $t);
                $capital = $derniere ? $restant : min($restant, $mensualite - $interet);
            }
            $restant -= $capital;
            $lignes[] = [
                'numero' => $k,
                'date_echeance' => $premiereEcheance->addMonthsNoOverflow($k - 1)->toDateString(),
                'capital' => $capital,
                'interet' => $interet,
                'montant' => $capital + $interet,
                'capital_restant' => $restant,
            ];
        }

        return $lignes;
    }

    /** Remplace l'échéancier du dossier (création, ou correction des conditions tant qu'aucun paiement n'est enregistré). */
    public function generer(Dossier $dossier): void
    {
        Cache::forget("echeanciers:existe:{$dossier->organisation}");
        $lignes = self::calculer((int) $dossier->montant_prete, (int) $dossier->duree_mois, (float) $dossier->taux_annuel,
            $dossier->methode_interets, $dossier->date_premiere_echeance);

        DB::transaction(function () use ($dossier, $lignes) {
            Echeance::where('dossier_id', $dossier->id)->delete();
            foreach ($lignes as $ligne) {
                Echeance::create($ligne + ['dossier_id' => $dossier->id]);
            }
            $dossier->update(['mensualite' => $lignes[0]['montant'] ?? 0]);
            $this->recalculer($dossier, journaliser: false);
        });
    }

    /** Rejoue les paiements non annulés, calcule les pénalités et met à jour l'impayé et le statut du dossier. */
    public function recalculer(Dossier $dossier, ?string $auteur = null, bool $journaliser = true): void
    {
        if (! $dossier->avec_echeancier) {
            return;
        }
        $aujourdhui = CarbonImmutable::today();
        $grace = app(Parametres::class)->entier($dossier->organisation, 'echeancier_jours_grace');
        $tauxJour = (float) $dossier->taux_penalite / 100 / 30;

        DB::transaction(function () use ($dossier, $aujourdhui, $grace, $tauxJour, $auteur, $journaliser) {
            $echeances = Echeance::where('dossier_id', $dossier->id)->orderBy('numero')->lockForUpdate()->get();
            if ($echeances->isEmpty()) {
                return;
            }

            // État de chaque échéance pendant le rejeu (pénalités accumulées en décimal, arrondies à l'Ariary)
            $etat = $echeances->map(fn (Echeance $e) => [
                'capital' => 0, 'interet' => 0, 'penalite' => 0, 'penaliteCourue' => 0.0, 'soldee' => null,
                'depuis' => $e->date_echeance->addDays($grace),
            ])->all();

            $courir = function (CarbonImmutable $jusquau) use ($echeances, &$etat, $tauxJour) {
                foreach ($echeances as $i => $e) {
                    $du = (int) $e->montant - $etat[$i]['capital'] - $etat[$i]['interet'];
                    if ($du > 0 && $jusquau->gt($etat[$i]['depuis'])) {
                        $etat[$i]['penaliteCourue'] += $du * $tauxJour * $etat[$i]['depuis']->diffInDays($jusquau);
                    }
                    if ($jusquau->gt($etat[$i]['depuis'])) {
                        $etat[$i]['depuis'] = $jusquau;
                    }
                }
            };

            $paiements = Paiement::where('dossier_id', $dossier->id)->whereNull('annule_le')->orderBy('date_paiement')->orderBy('id')->get();
            foreach ($paiements as $p) {
                $date = $p->date_paiement;
                $courir($date);
                $reste = (int) $p->montant;
                foreach ($echeances as $i => $e) {
                    if ($reste <= 0) {
                        break;
                    }
                    $echue = $e->date_echeance->lte($date);
                    // Échéances arrivées à terme : pénalités, intérêts, capital ; échéances futures : intérêts, capital
                    $parts = $echue ? ['penalite', 'interet', 'capital'] : ['interet', 'capital'];
                    foreach ($parts as $part) {
                        $du = match ($part) {
                            'penalite' => (int) round($etat[$i]['penaliteCourue']) - $etat[$i]['penalite'],
                            'interet' => (int) $e->interet - $etat[$i]['interet'],
                            'capital' => (int) $e->capital - $etat[$i]['capital'],
                        };
                        $pris = max(0, min($reste, $du));
                        $etat[$i][$part] += $pris;
                        $reste -= $pris;
                    }
                    if ($etat[$i]['soldee'] === null && $etat[$i]['capital'] + $etat[$i]['interet'] >= (int) $e->montant
                        && $etat[$i]['penalite'] >= (int) round($etat[$i]['penaliteCourue'])) {
                        $etat[$i]['soldee'] = $date;
                    }
                }
            }
            $courir($aujourdhui);

            $impaye = ['impaye_capital' => 0, 'impaye_interets' => 0, 'impaye_penalites' => 0];
            $premierImpaye = null;
            $resteTotal = 0;
            $capitalRestant = 0;
            foreach ($echeances as $i => $e) {
                $penalite = (int) round($etat[$i]['penaliteCourue']);
                $e->fill([
                    'paye_capital' => $etat[$i]['capital'], 'paye_interet' => $etat[$i]['interet'],
                    'penalite' => $penalite, 'paye_penalite' => $etat[$i]['penalite'],
                ]);
                $reste = $e->reste();
                $e->soldee_le = $reste <= 0 ? ($etat[$i]['soldee'] ?? $aujourdhui) : null;
                $e->save();

                $resteTotal += max(0, $reste);
                $capitalRestant += (int) $e->capital - $etat[$i]['capital'];
                if ($reste > 0 && $e->date_echeance->lt($aujourdhui)) {
                    $impaye['impaye_capital'] += (int) $e->capital - $etat[$i]['capital'];
                    $impaye['impaye_interets'] += (int) $e->interet - $etat[$i]['interet'];
                    $impaye['impaye_penalites'] += $penalite - $etat[$i]['penalite'];
                    $premierImpaye ??= $e->date_echeance;
                }
            }

            $statut = match (true) {
                $resteTotal <= 0 => Dossier::REGULARISE,
                $premierImpaye !== null => Dossier::EN_COURS,
                default => Dossier::A_JOUR,
            };
            $ancien = $dossier->statut;
            $dossier->fill($impaye + [
                'montant_impaye' => array_sum($impaye),
                'date_premier_impaye' => $premierImpaye?->toDateString(),
                'capital_restant_du' => $capitalRestant,
                'statut' => $statut,
                // Soldé : à la date du dernier paiement
                'regularise_le' => $statut === Dossier::REGULARISE ? ($dossier->regularise_le ?? $paiements->last()?->date_paiement ?? now()) : null,
            ])->save();

            if ($journaliser && $ancien !== $statut) {
                Modification::create(['dossier_id' => $dossier->id, 'champ' => 'statut',
                    'ancienne_valeur' => self::libelle($ancien), 'nouvelle_valeur' => self::libelle($statut).match ($statut) {
                        Dossier::EN_COURS => ' (échéance impayée)',
                        Dossier::A_JOUR => ' (échéances en retard payées)',
                        default => ' (prêt entièrement remboursé)',
                    }, 'auteur_nom' => $auteur ?? 'Calcul de l’échéancier']);
            }
        });
    }

    /** Recalcule tous les prêts avec échéancier (chaque matin : nouvelles échéances en retard, pénalités du jour). */
    public function recalculerOrganisation(?string $organisation = null): int
    {
        $n = 0;
        Dossier::where('avec_echeancier', true)->where('statut', '!=', Dossier::REGULARISE)
            ->when($organisation, fn ($q) => $q->where('organisation', $organisation))
            ->chunkById(200, function ($dossiers) use (&$n) {
                foreach ($dossiers as $dossier) {
                    $this->recalculer($dossier);
                    $n++;
                }
                $this->promesses->evaluerDossiers($dossiers->pluck('id')->all());
            });

        return $n;
    }

    /** Une fois par jour et par organisation, au premier passage (sans attendre la tâche du matin). */
    public function rattraper(string $organisation): void
    {
        Cache::remember("echeanciers:{$organisation}:".CarbonImmutable::today()->toDateString(), now()->endOfDay(),
            fn () => $this->recalculerOrganisation($organisation) + 1);
    }

    /**
     * Échéances non soldées des prêts de la portée, entre deux dates (incluses) : à rappeler au client avant la date,
     * à encaisser le jour même, ou en retard. Les plus proches d'abord.
     */
    public static function echeances(Contexte $contexte, ?CarbonImmutable $du, CarbonImmutable $au, ?string $agent = null, ?string $agence = null): \Illuminate\Database\Eloquent\Builder
    {
        return Echeance::query()
            ->join('dossiers', 'dossiers.id', '=', 'echeances.dossier_id')
            ->whereIn('echeances.dossier_id', $contexte->dossiers()->where('dossiers.avec_echeancier', true)
                ->where('dossiers.statut', '!=', Dossier::REGULARISE)->select('dossiers.id'))
            ->whereRaw('echeances.montant + echeances.penalite > echeances.paye_capital + echeances.paye_interet + echeances.paye_penalite')
            // whereDate : date stockée avec ou sans heure selon la base
            ->when($du, fn ($q) => $q->whereDate('echeances.date_echeance', '>=', $du->toDateString()))
            ->whereDate('echeances.date_echeance', '<=', $au->toDateString())
            ->when($agent === 'aucun', fn ($q) => $q->whereNull('dossiers.agent_identifiant'))
            ->when($agent && $agent !== 'aucun', fn ($q) => $q->where('dossiers.agent_identifiant', $agent))
            ->when($agence, fn ($q) => $q->where('dossiers.agence', $agence))
            ->select('echeances.*')
            ->with('dossier.debiteur.photo')
            ->orderBy('echeances.date_echeance')->orderBy('dossiers.numero_pret');
    }

    /** L'organisation gère-t-elle des prêts avec échéancier ? (onglet et indicateurs affichés seulement dans ce cas) */
    public static function organisationConcernee(string $organisation): bool
    {
        return Cache::remember("echeanciers:existe:{$organisation}", now()->addMinutes(10),
            fn () => Dossier::where('organisation', $organisation)->where('avec_echeancier', true)->exists() ? 1 : 0) === 1;
    }

    /** Reste à payer sur tout le prêt aujourd'hui (plafond d'un paiement). */
    public static function resteAPayer(Dossier $dossier): int
    {
        return (int) Echeance::where('dossier_id', $dossier->id)
            ->selectRaw('COALESCE(SUM(montant + penalite - paye_capital - paye_interet - paye_penalite), 0) AS reste')->value('reste');
    }

    private static function libelle(?string $statut): string
    {
        return match ($statut) {
            Dossier::EN_COURS => 'En cours',
            Dossier::A_JOUR => 'À jour',
            Dossier::REGULARISE => 'Soldé',
            default => (string) $statut,
        };
    }
}
