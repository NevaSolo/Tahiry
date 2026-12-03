<?php

namespace App\Http\Controllers;

use App\Models\Promesse;
use App\Services\Contexte;
use App\Services\ServicePromesses;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Écran « Promesses » (cahier des charges, section 4.5, maquette 9). */
class PromessesController extends Controller
{
    public const ONGLETS = [
        'aujourdhui' => 'Aujourd\'hui',
        'a_venir' => 'À venir',
        'en_retard' => 'En retard',
        'tenues' => 'Tenues',
        'rompues' => 'Rompues',
    ];

    public function index(Request $requete, Contexte $contexte, ServicePromesses $promesses): View
    {
        // Les promesses dont le délai vient de passer sont rompues sans attendre la tâche du matin
        $promesses->evaluerOrganisation($contexte->organisation, seulementEchues: true);

        $onglet = array_key_exists($requete->query('onglet'), self::ONGLETS) ? $requete->query('onglet') : 'aujourdhui';
        $compteurs = [];
        foreach (array_keys(self::ONGLETS) as $code) {
            $compteurs[$code] = $this->requete($contexte, $code)->count();
        }

        $liste = $this->requete($contexte, $onglet)
            ->with('dossier.debiteur')
            ->when(in_array($onglet, ['tenues', 'rompues'], true),
                fn (Builder $q) => $q->orderByDesc('statut_le'),
                fn (Builder $q) => $q->orderBy('echeance')->orderByDesc('montant'))
            ->paginate(25)->withQueryString();

        // Taux du mois : promesses dont le sort a été fixé ce mois-ci
        $mois = CarbonImmutable::now()->startOfMonth();
        $decidees = $this->base($contexte)->whereIn('promesses.statut', [Promesse::TENUE, Promesse::TENUE_PARTIE, Promesse::ROMPUE])
            ->where('promesses.statut_le', '>=', $mois)
            ->selectRaw('promesses.statut, COUNT(*) AS nombre, SUM(promesses.montant) AS promis, SUM(promesses.montant_paye) AS paye')
            ->groupBy('promesses.statut')->get()->keyBy('statut');

        return view('promesses.index', [
            'onglet' => $onglet,
            'compteurs' => $compteurs,
            'promesses' => $liste,
            'mois' => $mois,
            'decidees' => $decidees,
            'tolerance' => $contexte->parametre('tolerance_promesses'),
        ]);
    }

    /** Promesses des dossiers visibles par la personne. */
    private function base(Contexte $contexte): Builder
    {
        // Pas de select('promesses.*') : le taux du mois regroupe par statut (MySQL en only_full_group_by)
        return Promesse::query()->whereIn('promesses.dossier_id', $contexte->dossiers()->select('dossiers.id'));
    }

    private function requete(Contexte $contexte, string $onglet): Builder
    {
        $aujourdhui = CarbonImmutable::today()->toDateString();
        $requete = $this->base($contexte);

        return match ($onglet) {
            'aujourdhui' => $requete->where('statut', Promesse::EN_COURS)->whereDate('echeance', $aujourdhui),
            'a_venir' => $requete->where('statut', Promesse::EN_COURS)->whereDate('echeance', '>', $aujourdhui),
            'en_retard' => $requete->where('statut', Promesse::EN_COURS)->whereDate('echeance', '<', $aujourdhui),
            'tenues' => $requete->whereIn('statut', [Promesse::TENUE, Promesse::TENUE_PARTIE]),
            'rompues' => $requete->where('statut', Promesse::ROMPUE),
        };
    }
}
