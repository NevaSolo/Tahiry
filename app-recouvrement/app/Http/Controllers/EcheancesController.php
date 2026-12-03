<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Services\Contexte;
use App\Services\ServiceEcheancier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Écran « Échéances » : mensualités des prêts avec échéancier à encaisser aujourd'hui, à rappeler au client avant la
 * date, ou en retard. Portée habituelle : l'agent voit ses prêts, le superviseur son agence.
 */
class EcheancesController extends Controller
{
    public const ONGLETS = [
        'aujourdhui' => 'Aujourd’hui',
        'semaine' => '7 prochains jours',
        'mois' => '30 prochains jours',
        'retard' => 'En retard',
    ];

    public function index(Request $requete, Contexte $contexte, ServiceEcheancier $echeancier): View
    {
        $echeancier->rattraper($contexte->organisation);
        $f = $requete->validate([
            'onglet' => ['nullable', 'in:'.implode(',', array_keys(self::ONGLETS))],
            'agent' => ['nullable', 'string', 'max:64'],
            'agence' => ['nullable', 'string', 'max:255'],
        ]);
        $onglet = $f['onglet'] ?? 'aujourdhui';
        $agent = $contexte->estAgent() ? null : ($f['agent'] ?? null);
        $agence = isset($f['agence']) && in_array($f['agence'], $contexte->agencesVisibles(), true) ? $f['agence'] : null;

        $aujourdhui = CarbonImmutable::today();
        $periodes = [
            'aujourdhui' => [$aujourdhui, $aujourdhui],
            'semaine' => [$aujourdhui->addDay(), $aujourdhui->addDays(7)],
            'mois' => [$aujourdhui->addDay(), $aujourdhui->addDays(30)],
            'retard' => [null, $aujourdhui->subDay()],
        ];
        $requeteOnglet = fn (string $code) => ServiceEcheancier::echeances($contexte, $periodes[$code][0], $periodes[$code][1], $agent, $agence);

        $liste = $requeteOnglet($onglet);
        if ($onglet === 'retard') {
            $liste->reorder()->orderBy('echeances.date_echeance')->orderBy('dossiers.numero_pret');
        }
        $lignes = $liste->paginate(50)->withQueryString();

        $comptes = [];
        $montants = [];
        foreach (array_keys(self::ONGLETS) as $code) {
            $q = $requeteOnglet($code)->reorder();
            $comptes[$code] = (clone $q)->count();
            $montants[$code] = (int) (clone $q)->sum(DB::raw('echeances.montant + echeances.penalite - echeances.paye_capital - echeances.paye_interet - echeances.paye_penalite'));
        }

        return view('echeances.index', [
            'lignes' => $lignes,
            'onglet' => $onglet,
            'onglets' => self::ONGLETS,
            'comptes' => $comptes,
            'montants' => $montants,
            'filtres' => ['agent' => $agent, 'agence' => $agence],
            'agents' => $contexte->estAgent() ? collect() : Agent::affectables($contexte)->get(),
            'concernee' => ServiceEcheancier::organisationConcernee($contexte->organisation),
        ]);
    }
}
