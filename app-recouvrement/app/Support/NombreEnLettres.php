<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Écrit un nombre entier en toutes lettres, en français (règles traditionnelles, avec traits d'union).
 * Utilisé pour la mention « Arrêtée la présente facture à la somme de … ariary ».
 *
 *   NombreEnLettres::convertir(2160000)  → « deux millions cent soixante mille »
 *   NombreEnLettres::convertir(80)       → « quatre-vingts »
 */
class NombreEnLettres
{
    private const UNITES = [
        'zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf',
    ];

    private const DIZAINES = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];

    public static function convertir(int $nombre): string
    {
        if ($nombre < 0) {
            throw new InvalidArgumentException('Nombre négatif non pris en charge.');
        }

        if ($nombre === 0) {
            return 'zéro';
        }

        $morceaux = [];

        foreach ([1_000_000_000 => 'milliard', 1_000_000 => 'million'] as $valeur => $nom) {
            $quantite = intdiv($nombre, $valeur);
            if ($quantite > 0) {
                // « million » et « milliard » sont des noms : ils prennent un « s », et ne font pas tomber
                // celui de « cents » / « quatre-vingts » (« deux cents millions »), contrairement à « mille »
                $morceaux[] = self::moinsDeMille($quantite, final: true).' '.$nom.($quantite > 1 ? 's' : '');
                $nombre %= $valeur;
            }
        }

        $milliers = intdiv($nombre, 1000);
        if ($milliers > 0) {
            // « mille » est invariable, et on dit « mille » et non « un mille » ; « cent » et « vingt » restent sans « s » devant « mille »
            $morceaux[] = $milliers === 1 ? 'mille' : self::moinsDeMille($milliers, final: false).' mille';
            $nombre %= 1000;
        }

        if ($nombre > 0) {
            $morceaux[] = self::moinsDeMille($nombre, final: true);
        }

        return implode(' ', $morceaux);
    }

    /**
     * @param  bool  $final  le nombre termine-t-il l'expression ? (« deux cents » mais « deux cent mille »)
     */
    private static function moinsDeMille(int $n, bool $final): string
    {
        $centaines = intdiv($n, 100);
        $reste = $n % 100;
        $texte = '';

        if ($centaines > 0) {
            $texte = $centaines === 1 ? 'cent' : self::UNITES[$centaines].' cent';
            if ($centaines > 1 && $reste === 0 && $final) {
                $texte .= 's';
            }
        }

        if ($reste > 0) {
            $texte .= ($texte !== '' ? ' ' : '').self::moinsDeCent($reste, $final);
        }

        return $texte;
    }

    private static function moinsDeCent(int $n, bool $final): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }

        $dizaine = intdiv($n, 10);
        $unite = $n % 10;

        // 70-79 : soixante-dix… ; 90-99 : quatre-vingt-dix…
        if ($dizaine === 7 || $dizaine === 9) {
            $base = $dizaine === 7 ? 'soixante' : 'quatre-vingt';
            $suite = self::UNITES[10 + $unite];

            return $base.($dizaine === 7 && $unite === 1 ? ' et ' : '-').$suite;
        }

        if ($dizaine === 8) {
            // « quatre-vingts » seul en fin d'expression, « quatre-vingt-un », « quatre-vingt mille »
            return $unite === 0 ? 'quatre-vingt'.($final ? 's' : '') : 'quatre-vingt-'.self::UNITES[$unite];
        }

        $base = self::DIZAINES[$dizaine];

        return match ($unite) {
            0 => $base,
            1 => $base.' et un',
            default => $base.'-'.self::UNITES[$unite],
        };
    }
}
