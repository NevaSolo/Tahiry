<?php

namespace App\Http\Controllers;

use App\Support\Lecture;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Montants saisis « 1 250 000 » ou « 1 250 000 Ar » convertis en entiers avant validation.
     * Une saisie illisible est laissée telle quelle : la règle « integer » la refuse avec un message clair.
     */
    protected function lireMontants(Request $requete, array $champs): void
    {
        $lus = [];
        foreach ($champs as $champ) {
            $montant = Lecture::montant($requete->input($champ));
            if ($montant !== false) {
                $lus[$champ] = $montant;
            }
        }
        $requete->merge($lus);
    }
}
