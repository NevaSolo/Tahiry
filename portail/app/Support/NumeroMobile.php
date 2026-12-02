<?php

namespace App\Support;

/**
 * Numéro de téléphone mobile malgache, normalisé au format international pour l'envoi de SMS.
 *
 * Accepte « 034 12 345 67 », « 0341234567 », « +261 34 12 345 67 », « 261341234567 », « 00261… ».
 * Mobiles : 032 et 037 (Orange), 033 (Airtel), 034 et 038 (Telma), 039. Un fixe (020…) ne reçoit pas de SMS.
 */
class NumeroMobile
{
    private const PREFIXES = ['32', '33', '34', '37', '38', '39'];

    /** @return string|null « +261XXXXXXXXX », ou null si ce n'est pas un mobile malgache */
    public static function normaliser(?string $numero): ?string
    {
        if ($numero === null) {
            return null;
        }

        $chiffres = preg_replace('/[\s.\-()]/', '', $numero);

        $national = match (true) {
            (bool) preg_match('/^\+261(\d{9})$/', $chiffres, $m) => $m[1],
            (bool) preg_match('/^00261(\d{9})$/', $chiffres, $m) => $m[1],
            (bool) preg_match('/^261(\d{9})$/', $chiffres, $m) => $m[1],
            (bool) preg_match('/^0(\d{9})$/', $chiffres, $m) => $m[1],
            default => null,
        };

        if ($national === null || ! in_array(substr($national, 0, 2), self::PREFIXES, true)) {
            return null;
        }

        return '+261'.$national;
    }
}
