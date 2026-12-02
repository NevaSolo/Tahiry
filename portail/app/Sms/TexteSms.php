<?php

namespace App\Sms;

/**
 * Coût d'un texte SMS : nombre de segments facturés.
 *
 * Alphabet GSM 7 bits : 160 caractères (153 par segment au-delà). Un seul caractère hors de cet alphabet
 * (’, ê, ô, ç, emoji…) fait passer tout le message en UCS-2 : 70 caractères (67 par segment au-delà).
 */
class TexteSms
{
    // Alphabet GSM 03.38 de base (sans la table d'extension)
    private const GSM7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        .'¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';

    // Table d'extension : chaque caractère compte double
    private const GSM7_EXTENSION = '^{}\\[~]|€';

    public static function estGsm7(string $texte): bool
    {
        foreach (mb_str_split($texte) as $caractere) {
            if (! str_contains(self::GSM7, $caractere) && ! str_contains(self::GSM7_EXTENSION, $caractere)) {
                return false;
            }
        }

        return true;
    }

    public static function segments(string $texte): int
    {
        if ($texte === '') {
            return 0;
        }

        if (self::estGsm7($texte)) {
            $longueur = 0;
            foreach (mb_str_split($texte) as $caractere) {
                $longueur += str_contains(self::GSM7_EXTENSION, $caractere) ? 2 : 1;
            }

            return $longueur <= 160 ? 1 : (int) ceil($longueur / 153);
        }

        $longueur = mb_strlen($texte);

        return $longueur <= 70 ? 1 : (int) ceil($longueur / 67);
    }
}
