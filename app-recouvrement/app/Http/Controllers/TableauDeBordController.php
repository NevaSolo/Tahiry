<?php

namespace App\Http\Controllers;

use App\Services\Contexte;
use App\Services\ServicePromesses;
use App\Services\TableauDeBord;
use Illuminate\View\View;

/** Page d'accueil de l'outil : tableau de bord (cahier des charges, section 4.1, maquette 5). */
class TableauDeBordController extends Controller
{
    public function __invoke(Contexte $contexte, TableauDeBord $tableau, ServicePromesses $promesses): View
    {
        // Prêts avec échéancier : échéances arrivées à terme et pénalités du jour, sans attendre la tâche du matin
        app(\App\Services\ServiceEcheancier::class)->rattraper($contexte->organisation);
        // Les promesses dont le délai vient de passer sont rompues sans attendre la tâche du matin
        $promesses->evaluerOrganisation($contexte->organisation, seulementEchues: true);

        return view('tableau.index', ['donnees' => $tableau->calculer($contexte)]);
    }
}
