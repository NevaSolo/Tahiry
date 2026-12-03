<?php

namespace App\Support;

use DateTimeInterface;

/** Affichage : montants en Ariary, dates à la malgache. */
final class Format
{
    /** 1250000 → « 1 250 000 Ar » (espaces fines insécables). */
    public static function ariary(?int $montant): string
    {
        return $montant === null ? '—' : number_format($montant, 0, ',', "\u{202F}")."\u{00A0}Ar";
    }

    public static function nombre(?int $n): string
    {
        return $n === null ? '—' : number_format($n, 0, ',', "\u{202F}");
    }

    public static function date(?DateTimeInterface $date): string
    {
        return $date ? $date->format('d/m/Y') : '—';
    }

    public static function dateHeure(?DateTimeInterface $date): string
    {
        return $date ? $date->format('d/m/Y à H:i') : '—';
    }
}
