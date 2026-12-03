<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Models\Promesse;
use App\Services\Contexte;
use App\Services\ServicePromesses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * « Ma file du jour » : les dossiers affectés à la personne, dans l'ordre où les traiter (maquette 12).
 *
 * 1. promesse rompue depuis la dernière action ;
 * 2. promesse qui arrive à échéance aujourd'hui ou déjà dépassée ;
 * 3. dossier jamais relancé ;
 * 4. dossier sans action depuis 7 jours.
 * À rang égal : priorité retard × montant. Les dossiers traités aujourd'hui passent dans « Déjà traités ».
 */
class FileController extends Controller
{
    public function index(Contexte $contexte, ServicePromesses $promesses): View
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre accès est en lecture seule : aucun dossier ne vous est affecté.');
        app(\App\Services\ServiceEcheancier::class)->rattraper($contexte->organisation);
        $promesses->evaluerOrganisation($contexte->organisation, seulementEchues: true);

        $dossiers = Dossier::query()
            ->where('organisation', $contexte->organisation)
            ->where('agent_identifiant', $contexte->identifiant)
            ->where('statut', Dossier::EN_COURS)
            ->with(['debiteur.photo', 'promesses' => fn ($q) => $q->where('statut', '!=', Promesse::REMPLACEE)->latest('id')])
            ->with('lettres:id,dossier_id,modele,cree_le')
            ->withCount('relances')
            ->get();

        $aujourdhui = CarbonImmutable::today();
        $limiteAction = CarbonImmutable::now()->subDays((int) $contexte->parametre('file_sans_action_jours'));
        $file = collect();
        $traites = collect();

        foreach ($dossiers as $dossier) {
            $promesse = $dossier->promesses->first();
            $action = $dossier->derniere_action_le;

            if ($action && $action->isToday()) {
                $traites->push($dossier);

                continue;
            }

            // Raison affichée : texte français (clé de traduction) et ses paramètres
            [$rang, $raison, $parametres] = match (true) {
                $promesse?->statut === Promesse::ROMPUE && (! $action || $promesse->statut_le > $action) => [0, 'Promesse rompue (:montant)', ['montant' => \App\Support\Format::ariary((int) $promesse->montant)]],
                $promesse?->statut === Promesse::EN_COURS && $promesse->echeance->lessThanOrEqualTo($aujourdhui) => [1, $promesse->echeance->equalTo($aujourdhui) ? 'Promesse aujourd’hui' : 'Promesse en retard', []],
                $dossier->relances_count === 0 => [2, 'Jamais relancé', []],
                ! $action || $action < $limiteAction => [3, $action ? 'Sans action depuis :n j' : 'Aucune action', $action ? ['n' => (int) $action->diffInDays(now())] : []],
                default => [null, null, []],
            };

            if ($rang !== null) {
                $dossier->setAttribute('rang', $rang);
                $dossier->setAttribute('raison', $raison);
                $dossier->setAttribute('raison_params', $parametres);
                $file->push($dossier);
            }
        }

        $file = $file->sortBy([['rang', 'asc'], fn ($a, $b) => $b->joursRetard() * $b->montant_impaye <=> $a->joursRetard() * $a->montant_impaye])->values();

        // Échéances à encaisser aujourd'hui et à rappeler avant la date (prêts avec échéancier de la personne)
        $rappel = (int) $contexte->parametre('echeances_rappel_jours');
        $echeances = \App\Services\ServiceEcheancier::echeances($contexte, $aujourdhui, $aujourdhui->addDays($rappel), $contexte->identifiant)->get();

        return view('file.index', [
            'echeances' => $echeances,
            'rappel' => $rappel,
            'file' => $file,
            'traites' => $traites,
            'promessesDuJour' => $this->promessesDuJour($dossiers),
            'total' => $dossiers->count(),
        ]);
    }

    private function promessesDuJour(Collection $dossiers): int
    {
        return $dossiers->filter(fn (Dossier $d) => ($p = $d->promesses->first()) && $p->statut === Promesse::EN_COURS && $p->echeance->isToday())->count();
    }
}
