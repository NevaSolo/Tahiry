<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Lecture tolérante des valeurs saisies ou importées (fichiers des banques, formulaires).
 * Montants en Ariary entiers, dates au format malgache courant (jj/mm/aaaa) ou ISO, ou numéro de série Excel.
 */
final class Lecture
{
    /**
     * « 1 250 000 », « 1250000,00 », « 1.250.000 », « 1 250 000 Ar », 1250000.4 → 1250000.
     * null si vide ; false si illisible ou négatif.
     */
    public static function montant(mixed $valeur): int|false|null
    {
        if ($valeur === null) {
            return null;
        }
        if (is_int($valeur)) {
            return $valeur >= 0 ? $valeur : false;
        }
        if (is_float($valeur)) {
            return $valeur >= 0 ? (int) round($valeur) : false;
        }

        $texte = trim((string) $valeur);
        if ($texte === '' || $texte === '-') {
            return null;
        }
        // Espaces (y compris insécables), devise
        $texte = preg_replace('/[\s\x{00A0}\x{202F}]+|ariary|ar|mga/iu', '', $texte);
        if ($texte === '' || ! preg_match('/^\d[\d.,]*$/', $texte)) {
            return false;
        }

        $point = strrpos($texte, '.');
        $virgule = strrpos($texte, ',');
        if ($point !== false && $virgule !== false) {
            // Les deux : le dernier est le séparateur décimal
            $decimal = $point > $virgule ? '.' : ',';
        } elseif ($virgule !== false || $point !== false) {
            $sep = $virgule !== false ? ',' : '.';
            // Un seul séparateur suivi de 1 ou 2 chiffres : décimales ; sinon séparateur de milliers
            $decimal = (substr_count($texte, $sep) === 1 && preg_match('/\\'.$sep.'\d{1,2}$/', $texte)) ? $sep : null;
        } else {
            $decimal = null;
        }

        if ($decimal) {
            [$entier, $decimales] = [substr($texte, 0, strrpos($texte, $decimal)), substr($texte, strrpos($texte, $decimal) + 1)];
            $entier = str_replace(['.', ','], '', $entier);

            return (int) round((float) ($entier.'.'.$decimales));
        }

        return (int) str_replace(['.', ','], '', $texte);
    }

    /** « 15/03/2026 », « 15-03-26 », « 2026-03-15 », « 2026-03-15 00:00:00 », 46096 (série Excel). null si vide, false si illisible. */
    public static function date(mixed $valeur): CarbonImmutable|false|null
    {
        if ($valeur === null) {
            return null;
        }
        $texte = trim((string) $valeur);
        if ($texte === '') {
            return null;
        }

        // Numéro de série Excel (jours depuis le 30/12/1899), éventuellement avec une heure
        if (preg_match('/^\d{5}(\.\d+)?$/', $texte)) {
            $jours = (int) floor((float) $texte);

            return $jours > 20000 && $jours < 80000 ? CarbonImmutable::create(1899, 12, 30)->addDays($jours)->startOfDay() : false;
        }

        $texte = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?.*$/', '', $texte);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $texte, $m)) {
            [$a, $mo, $j] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2}|\d{4})$#', $texte, $m)) {
            [$j, $mo, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($a < 100) {
                $a += 2000;
            }
        } else {
            return false;
        }

        return checkdate($mo, $j, $a) ? CarbonImmutable::create($a, $mo, $j)->startOfDay() : false;
    }

    /** Forme comparable d'un libellé : minuscules, sans accents ni ponctuation (« N° de prêt » → « ndepret »). */
    public static function cle(?string $texte): string
    {
        $texte = mb_strtolower(trim((string) $texte));
        $texte = strtr($texte, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ỳ' => 'y']);

        return preg_replace('/[^a-z0-9]/', '', $texte);
    }
}
