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
use Illuminate\Validation\ValidationException;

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

    /**
     * Purge (décision du 03/12/2026) : les pièces d'un dossier régularisé depuis plus de N jours sont effacées ;
     * la photo d'identité et la CIN du client aussi, quand plus aucun de ses prêts n'est en cours ou récent.
     * La ligne reste dans l'historique avec le motif. Renvoie le nombre de pièces effacées.
     */
    public function purger(?string $organisation = null): int
    {
        $jours = (int) config('recouvrement.pieces_conservation_jours');
        $limite = now()->subDays($jours);
        $ancien = fn ($q) => $q->where('statut', Dossier::REGULARISE)->where('regularise_le', '<=', $limite);
        $recent = fn ($q) => $q->where(fn ($r) => $r->where('statut', '!=', Dossier::REGULARISE)->orWhereNull('regularise_le')->orWhere('regularise_le', '>', $limite));

        $pieces = Piece::actives()
            ->when($organisation, fn ($q) => $q->where('organisation', $organisation))
            ->where(fn ($q) => $q
                // Pièce d'un dossier régularisé depuis longtemps
                ->where(fn ($p) => $p->whereNotNull('dossier_id')->whereHas('dossier', $ancien))
                // Pièce du client (photo, CIN) : tous ses prêts sont régularisés depuis longtemps
                ->orWhere(fn ($p) => $p->whereNull('dossier_id')
                    ->whereHas('debiteur.dossiers')
                    ->whereDoesntHave('debiteur.dossiers', $recent)));

        $motif = "Purge automatique : conservation de {$jours} jours après la régularisation écoulée";
        $nombre = 0;
        $pieces->lazyById(200)->each(function (Piece $piece) use ($motif, &$nombre) {
            Storage::disk('local')->delete(array_filter([$piece->chemin, $piece->miniature]));
            $piece->update(['supprime_le' => now(), 'supprime_par_nom' => 'Tahiry (purge automatique)', 'motif_suppression' => $motif,
                'chemin' => null, 'miniature' => null]);
            $nombre++;
        });

        return $nombre;
    }

    public function journaliser(Piece $piece, string $action, Contexte $contexte): void
    {
        ConsultationPiece::create(['piece_id' => $piece->id, 'identifiant' => $contexte->identifiant, 'nom' => $contexte->nom, 'action' => $action]);
    }

    private function ouvrirImage(string $chemin, string $mime): ?GdImage
    {
        // Seconde barrière (la règle DimensionsImage refuse déjà ces photos au formulaire) : ne jamais décoder
        // une image dont la taille ferait dépasser la mémoire du serveur (erreur fatale, page 500).
        $dimensions = @getimagesize($chemin);
        if (! $dimensions) {
            return null;
        }
        $pixels = $dimensions[0] * $dimensions[1];
        if ($pixels > (int) config('recouvrement.pieces_pixels_max')) {
            throw ValidationException::withMessages(['fichier' => 'La photo est trop grande pour être traitée. Reprenez-la en qualité standard.']);
        }
        $this->reserverMemoire($pixels);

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

        // Réduire d'abord : la rotation, qui crée une copie de l'image, porte ainsi sur 1 600 px et non sur la photo entière
        $image = $this->redimensionner($image, self::COTE_MAX);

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

    /**
     * Relève la limite de mémoire de PHP le temps de traiter une photo, si nécessaire, sans dépasser
     * « pieces_memoire_max ». Une image décodée par GD occupe environ 5 octets par pixel, plus la copie réduite.
     */
    private function reserverMemoire(int $pixels): void
    {
        $besoin = memory_get_usage(true) + (int) ($pixels * 5 * 1.2) + 32 * 1024 * 1024;
        $actuelle = $this->enOctets((string) ini_get('memory_limit'));
        $plafond = $this->enOctets((string) config('recouvrement.pieces_memoire_max'));

        if ($actuelle !== -1 && $actuelle < $besoin) {
            ini_set('memory_limit', (string) min($besoin, max($plafond, $actuelle)));
        }
    }

    /** « 128M » → 134217728 ; « -1 » (illimité) → -1. */
    private function enOctets(string $valeur): int
    {
        $valeur = trim($valeur);
        if ($valeur === '-1') {
            return -1;
        }
        $nombre = (int) $valeur;

        return match (strtoupper(substr($valeur, -1))) {
            'G' => $nombre * 1024 ** 3,
            'M' => $nombre * 1024 ** 2,
            'K' => $nombre * 1024,
            default => $nombre,
        };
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
