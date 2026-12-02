<?php

namespace App\Support;

/** Affichage d'une taille de fichier en français : 1024 → « 1 Mo », 512 → « 512 Ko », 1536 → « 1,5 Mo ». */
class Taille
{
    public static function lisible(int $ko): string
    {
        if ($ko < 1024) {
            return "{$ko} Ko";
        }

        $mo = round($ko / 1024, 1);

        return str_replace('.', ',', (string) ($mo == (int) $mo ? (int) $mo : $mo)).' Mo';
    }
}
