<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Models\Piece;
use App\Services\Contexte;
use App\Services\ServicePieces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photo d'identité et pièces jointes d'un dossier (cahier des charges, section 3.4). */
class PieceController extends Controller
{
    public function __construct(private readonly ServicePieces $service) {}

    /** Règles communes de validation d'un fichier (aussi utilisées pour la photo d'une relance et le reçu d'un paiement). */
    public static function regleFichier(): array
    {
        return ['file', 'max:'.config('recouvrement.pieces_taille_max'), 'mimetypes:'.implode(',', config('recouvrement.pieces_mimes')), new \App\Rules\DimensionsImage];
    }

    public static function messagesFichier(string $champ): array
    {
        return [
            "{$champ}.max" => 'Le fichier dépasse 5 Mo.',
            "{$champ}.mimetypes" => 'Format non accepté : photo (JPEG, PNG, WebP) ou PDF.',
            "{$champ}.uploaded" => 'Le fichier n\'a pas pu être envoyé : réessayez avec un fichier plus léger.',
        ];
    }

    public function store(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $contexte->verifierPortee($dossier);
        abort_unless($contexte->peutAgir(), 403, 'Votre accès est en lecture seule.');

        $donnees = $requete->validate([
            'fichier' => ['required', ...self::regleFichier()],
            'type' => ['required', Rule::in(array_keys(Piece::TYPES))],
        ], self::messagesFichier('fichier') + ['fichier.required' => 'Choisissez un fichier ou prenez une photo.']);

        if ($donnees['type'] === 'photo_identite' && ! str_starts_with((string) $requete->file('fichier')->getMimeType(), 'image/')) {
            return back()->withErrors(['fichier' => 'La photo d\'identité doit être une image.']);
        }

        $piece = $this->service->ajouter($requete->file('fichier'), $dossier, $donnees['type'], $contexte);
        $dossier->update(['derniere_action_le' => now()]);

        return redirect()->route('dossiers.show', [$dossier, 'onglet' => 'pieces'])
            ->with('succes', $piece->libelle().' ajoutée.');
    }

    /** Ouverture dans le navigateur (image en grand, lecteur PDF) : journalisée. */
    public function show(Piece $piece, Contexte $contexte): StreamedResponse
    {
        return $this->servir($piece, $contexte, 'ouverture', 'inline');
    }

    public function telecharger(Piece $piece, Contexte $contexte): StreamedResponse
    {
        return $this->servir($piece, $contexte, 'telechargement', 'attachment');
    }

    /** Aperçu réduit pour les listes (non journalisé : ce n'est pas l'ouverture du document). */
    public function miniature(Piece $piece, Contexte $contexte): Response
    {
        $contexte->verifierPiece($piece);
        abort_unless($piece->miniature && Storage::disk('local')->exists($piece->miniature), 404);

        return Storage::disk('local')->response($piece->miniature, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $requete, Piece $piece, Contexte $contexte): RedirectResponse
    {
        $contexte->verifierPiece($piece);
        abort_unless($contexte->peutSupprimerPiece(), 403, 'Seul un administrateur peut supprimer une pièce jointe.');
        abort_if($piece->estSupprimee(), 404);

        $donnees = $requete->validate(['motif' => ['required', 'string', 'min:5', 'max:255']], [
            'motif.required' => 'Indiquez le motif de la suppression.',
            'motif.min' => 'Précisez le motif de la suppression.',
        ]);
        $this->service->supprimer($piece, $donnees['motif'], $contexte);

        return back()->with('succes', $piece->libelle().' supprimée.');
    }

    private function servir(Piece $piece, Contexte $contexte, string $action, string $disposition): StreamedResponse
    {
        $contexte->verifierPiece($piece);
        abort_unless($piece->chemin && Storage::disk('local')->exists($piece->chemin), 404);
        $this->service->journaliser($piece, $action, $contexte);

        $extension = pathinfo($piece->chemin, PATHINFO_EXTENSION);
        $nom = pathinfo($piece->nom, PATHINFO_FILENAME) ?: 'piece';

        return Storage::disk('local')->response($piece->chemin, $nom.'.'.$extension, [
            'Content-Type' => $piece->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', // seuls JPEG, PNG, WebP et PDF sont acceptés (pas de SVG ni de HTML)
        ], $disposition);
    }
}
