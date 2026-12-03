<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Refuse une photo trop grande pour être réduite par le serveur.
 *
 * Seul l'en-tête du fichier est lu (getimagesize) : aucune image n'est décodée ici.
 * Un PDF ou un fichier qui n'est pas une image n'est pas concerné (les autres règles s'en chargent).
 */
class DimensionsImage implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $dimensions = @getimagesize($value->getRealPath());
        if (! $dimensions) {
            return;
        }

        $pixels = $dimensions[0] * $dimensions[1];
        $max = (int) config('recouvrement.pieces_pixels_max');

        if ($pixels > $max) {
            $fail(sprintf(
                'La photo est trop grande (%s × %s pixels, %s mégapixels ; %s au maximum). Reprenez-la en qualité standard ou réduisez-la avant de l’envoyer.',
                number_format($dimensions[0], 0, ',', ' '),
                number_format($dimensions[1], 0, ',', ' '),
                number_format($pixels / 1_000_000, 0, ',', ' '),
                number_format($max / 1_000_000, 0, ',', ' '),
            ));
        }
    }
}
