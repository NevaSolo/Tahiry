<?php

namespace App\Support;

/**
 * Taille maximale réellement acceptée pour un fichier envoyé, en Ko.
 *
 * PHP refuse avant Laravel tout fichier au-delà de upload_max_filesize (ou d'un corps au-delà de post_max_size) :
 * l'application ne doit donc jamais promettre plus que cette limite du serveur.
 */
class LimiteEnvoi
{
    public static function ko(int $voulu): int
    {
        $serveur = min(self::enKo(ini_get('upload_max_filesize')), self::enKo(ini_get('post_max_size')));

        return $serveur > 0 ? min($voulu, $serveur) : $voulu;
    }

    /** « 2M » → 2048, « 512K » → 512, « 1G » → 1048576 ; 0 = pas de limite. */
    public static function enKo(string|false $valeur): int
    {
        $valeur = trim((string) $valeur);
        if ($valeur === '' || $valeur === '0' || $valeur === '-1') {
            return 0;
        }

        $nombre = (float) $valeur;

        return (int) match (strtoupper(substr($valeur, -1))) {
            'G' => $nombre * 1024 * 1024,
            'M' => $nombre * 1024,
            'K' => $nombre,
            default => $nombre / 1024,
        };
    }
}
