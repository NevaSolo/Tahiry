<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\IndicateursPlateforme;
use Inertia\Inertia;
use Inertia\Response;

/** Tableau de bord du back-office éditeur (F-63, maquette 8). */
class TableauDeBordController extends Controller
{
    public function __invoke(IndicateursPlateforme $indicateurs): Response
    {
        return Inertia::render('Admin/TableauDeBord', ['indicateurs' => $indicateurs->calculer()]);
    }
}
