<?php

namespace App\Services;

use App\Models\ConsultationPiece;
use App\Models\Dossier;
use App\Models\Piece;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photos d'identité et pièces jointes (cahier des charges, section 3.4).
 *
 * - Stockage privé (disque « local », jamais de lien public) : les fichiers ne sortent que par l'outil, droits vérifiés.
 * - Les grandes photos sont réduites (1 600 px) et réenregistrées : place gagnée, métadonnées (dont la position GPS) retirées.
 * - Chaque image a une miniature JPEG pour les listes.
 * - Suppression (administrateur, avec motif) : le fichier est effacé, la ligne reste pour l'historique.
 */
class ServicePieces
{
    private const COTE_MAX = 1600;

    private const COTE_MINIATURE = 320;

    public function ajouter(UploadedFile $fichier, Dossier $dossier, string $type, Contexte $contexte, ?int $relanceId = null, ?int $paiementId = null): Piece
    {
        $mime = $fichier->getMimeType();
        $extension = match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => 'pdf',
        };
        $dossierStockage = 'pieces/'.$dossier->organisation.'/'.now()->format('Y/m');
        $base = Str::uuid()->toString();
        $chemin = $dossierStockage.'/'.$base.'.'.$extension;
        $miniature = null;

        $image = str_starts_with($mime, 'image/') ? $this->ouvrirImage($fichier->getRealPath(), $mime) : null;
        if ($image) {
            $image = $this->redimensionner($image, self::COTE_MAX);
            Storage::disk('local')->put($chemin, $this->encoder($image, $mime));
            $miniature = $dossierStockage.'/'.$base.'_mini.jpg';
            Storage::disk('local')->put($miniature, $this->encoder($this->redimensionner($image, self::COTE_MINIATURE), 'image/jpeg', 75));
        } else {
            Storage::disk('local')->putFileAs($dossierStockage, $fichier, $base.'.'.$extension);
        }

        return Piece::create([
            'organisation' => $dossier->organisation,
            'debiteur_id' => $dossier->debiteur_id,
            'dossier_id' => $dossier->id,
            'relance_id' => $relanceId,
            'paiement_id' => $paiementId,
            'type' => $type,
            'nom' => mb_substr($fichier->getClientOriginalName() ?: 'piece.'.$extension, 0, 255),
            'mime' => $mime,
            'taille' => Storage::disk('local')->size($chemin),
            'chemin' => $chemin,
            'miniature' => $miniature,
            'auteur_identifiant' => $contexte->identifiant,
            'auteur_nom' => $contexte->nom,
        ]);
    }

    public function supprimer(Piece $piece, string $motif, Contexte $contexte): void
    {
        DB::transaction(function () use ($piece, $motif, $contexte) {
            Storage::disk('local')->delete(array_filter([$piece->chemin, $piece->miniature]));
            $piece->update(['supprime_le' => now(), 'supprime_par_nom' => $contexte->nom, 'motif_suppression' => $motif,
                'chemin' => null, 'miniature' => null]);
        });
    }

    public function journaliser(Piece $piece, string $action, Contexte $contexte): void
    {
        ConsultationPiece::create(['piece_id' => $piece->id, 'identifiant' => $contexte->identifiant, 'nom' => $contexte->nom, 'action' => $action]);
    }

    private function ouvrirImage(string $chemin, string $mime): ?GdImage
    {
        // Image illisible ou piégée : refusée plus haut par la validation ; ici, simplement ignorée
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($chemin),
            'image/png' => @imagecreatefrompng($chemin),
            'image/webp' => @imagecreatefromwebp($chemin),
            default => false,
        };
        if (! $image) {
            return null;
        }

        // Photo prise au téléphone : appliquer l'orientation EXIF avant de retirer les métadonnées
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($chemin)['Orientation'] ?? 1);
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        return $image;
    }

    private function redimensionner(GdImage $image, int $coteMax): GdImage
    {
        [$l, $h] = [imagesx($image), imagesy($image)];
        if (max($l, $h) <= $coteMax) {
            return $image;
        }
        $ratio = $coteMax / max($l, $h);
        $nouvelle = imagecreatetruecolor(max(1, (int) round($l * $ratio)), max(1, (int) round($h * $ratio)));
        imagealphablending($nouvelle, false);
        imagesavealpha($nouvelle, true);
        imagecopyresampled($nouvelle, $image, 0, 0, 0, 0, imagesx($nouvelle), imagesy($nouvelle), $l, $h);

        return $nouvelle;
    }

    private function encoder(GdImage $image, string $mime, int $qualite = 85): string
    {
        ob_start();
        match ($mime) {
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, $qualite),
            default => imagejpeg($this->surFondBlanc($image), null, $qualite),
        };

        return (string) ob_get_clean();
    }

    /** JPEG sans transparence : fond blanc plutôt que noir. */
    private function surFondBlanc(GdImage $image): GdImage
    {
        $fond = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
        imagecopy($fond, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $fond;
    }
}
