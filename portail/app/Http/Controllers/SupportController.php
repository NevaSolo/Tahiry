<?php

namespace App\Http\Controllers;

use App\Actions\Support\GererTickets;
use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\MessageSupport;
use App\Models\Outil;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Assistance côté client (F-41) : demandes, fil d'échange, coordonnées du support. */
class SupportController extends Controller
{
    public function index(Request $requete): Response
    {
        $u = $requete->user();

        return Inertia::render('Support/Index', [
            'tickets' => TicketSupport::visiblesPar($u)->with(['outil:id,nom', 'utilisateur:id,prenom,nom'])
                ->orderByRaw("CASE WHEN statut = 'resolu' THEN 1 ELSE 0 END")->orderByDesc('dernier_message_le')
                ->paginate(20)->withQueryString()
                ->through(fn (TicketSupport $t) => self::resume($t)),
            'voitTouteLOrganisation' => $u->estAdminOrganisation(),
            'contact' => self::contact(),
            'categories' => array_map(__(...), TicketSupport::CATEGORIES),
            // Articles d'aide proposés pendant la rédaction d'une demande (F-42)
            'articles' => AideController::articlesPublies($u->langueEffective()),
            'outils' => OutilsSouscrits::pour($u->organisation)->map(fn (Outil $o) => ['id' => $o->id, 'nom' => $o->nom])->values(),
            'contraintesPiece' => ['types' => GererTickets::TYPES_PIECES, 'tailleMaxKo' => GererTickets::tailleMaxKo()],
        ]);
    }

    public function store(Request $requete, GererTickets $tickets): RedirectResponse
    {
        $donnees = $requete->validate([
            'categorie' => ['required', Rule::in(array_keys(TicketSupport::CATEGORIES))],
            'outil_id' => ['nullable', 'integer', Rule::exists('outils', 'id')],
            'sujet' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'bloquant' => ['boolean'],
            'piece' => self::reglePiece(),
        ], self::messages());

        $ticket = $tickets->creer($requete->user(), $donnees, $requete->file('piece'));

        return redirect()->route('support.show', $ticket)
            ->with('succes', __($ticket->bloquant
                ? 'Demande :reference envoyée. L’équipe Tahiry vous répond ici et par e-mail, en priorité.'
                : 'Demande :reference envoyée. L’équipe Tahiry vous répond ici et par e-mail, sous 24 h ouvrées.', ['reference' => $ticket->reference()]));
    }

    public function show(Request $requete, TicketSupport $ticket): Response
    {
        $this->autoriser($requete->user(), $ticket);
        $ticket->load(['outil:id,nom', 'utilisateur:id,prenom,nom', 'messages' => fn ($q) => $q->where('interne', false)->with('auteur:id,prenom,nom')]);

        return Inertia::render('Support/Show', [
            'ticket' => self::resume($ticket),
            'messages' => $ticket->messages->map(fn (MessageSupport $m) => self::message($m))->values(),
            'contact' => self::contact(),
            'contraintesPiece' => ['types' => GererTickets::TYPES_PIECES, 'tailleMaxKo' => GererTickets::tailleMaxKo()],
        ]);
    }

    public function repondre(Request $requete, TicketSupport $ticket, GererTickets $tickets): RedirectResponse
    {
        $this->autoriser($requete->user(), $ticket);
        $donnees = $requete->validate(['corps' => ['required', 'string', 'max:5000'], 'piece' => self::reglePiece()], self::messages());

        $rouverte = $ticket->statut === 'resolu';
        $tickets->repondre($ticket, $requete->user(), $donnees['corps'], $requete->file('piece'));

        return back()->with('succes', $rouverte ? __('Message envoyé : la demande est rouverte.') : __('Message envoyé à l’équipe Tahiry.'));
    }

    public function resoudre(Request $requete, TicketSupport $ticket, GererTickets $tickets): RedirectResponse
    {
        $this->autoriser($requete->user(), $ticket);
        $tickets->mettreAJour($ticket, $requete->user(), ['statut' => 'resolu']);

        return back()->with('succes', __('Merci ! La demande est close. Écrivez un nouveau message pour la rouvrir si besoin.'));
    }

    /** Pièce jointe : seulement pour qui voit la demande, jamais celle d'une note interne côté client. */
    public function piece(Request $requete, MessageSupport $message): StreamedResponse
    {
        $u = $requete->user();
        $ticket = $message->ticket;
        $equipe = $u->estSuperAdmin();

        abort_unless($message->chemin_piece && ($equipe || (! $message->interne && $this->peutVoir($u, $ticket))), 404);
        abort_unless(Storage::disk('local')->exists($message->chemin_piece), 404);

        $affichable = $message->estImage() || $message->type_piece === 'application/pdf';

        return Storage::disk('local')->response($message->chemin_piece, $message->nom_piece, [
            'Content-Type' => $message->type_piece,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $affichable ? 'inline' : 'attachment');
    }

    // --- Partagé avec le back-office ---

    public static function resume(TicketSupport $t): array
    {
        return [
            'id' => $t->id,
            'reference' => $t->reference(),
            'sujet' => $t->sujet,
            'categorie' => $t->categorie,
            'libelleCategorie' => isset(TicketSupport::CATEGORIES[$t->categorie]) ? __(TicketSupport::CATEGORIES[$t->categorie]) : $t->categorie,
            'outil' => $t->outil?->nom,
            'bloquant' => $t->bloquant,
            'statut' => $t->statut,
            'auteur' => $t->utilisateur?->nom_complet,
            'creeLe' => $t->cree_le?->toIso8601String(),
            'dernierMessageLe' => $t->dernier_message_le?->toIso8601String(),
            'resoluLe' => $t->resolu_le?->toIso8601String(),
        ];
    }

    public static function message(MessageSupport $m): array
    {
        return [
            'id' => $m->id,
            'corps' => $m->corps,
            'deLEquipe' => $m->de_l_equipe,
            'interne' => $m->interne,
            'auteur' => $m->de_l_equipe ? ($m->auteur ? __(':prenom · équipe Tahiry', ['prenom' => $m->auteur->prenom]) : __('Équipe Tahiry')) : ($m->auteur?->nom_complet ?? __('Utilisateur supprimé')),
            'creeLe' => $m->cree_le?->toIso8601String(),
            'piece' => $m->nom_piece ? [
                'nom' => $m->nom_piece,
                'taille' => $m->taille_piece,
                'image' => $m->estImage(),
                'url' => route('support.piece', $m),
            ] : null,
        ];
    }

    public static function contact(): array
    {
        $whatsapp = preg_replace('/\D/', '', (string) config('tahiry.support.whatsapp'));

        return [
            'whatsapp' => config('tahiry.support.whatsapp'),
            'lienWhatsapp' => $whatsapp ? "https://wa.me/{$whatsapp}?text=".rawurlencode('Bonjour, j’ai besoin d’aide sur Tahiry.') : null,
            'telephone' => config('tahiry.support.telephone'),
            'email' => config('tahiry.support.email'),
            'horaires' => __(config('tahiry.support.horaires')),
            'fictif' => (bool) config('tahiry.editeur.fictif'),
        ];
    }

    public static function reglePiece(): array
    {
        return ['nullable', 'file', 'mimes:'.GererTickets::TYPES_PIECES, 'max:'.GererTickets::tailleMaxKo()];
    }

    public static function messages(): array
    {
        return [
            'categorie.required' => __('Choisissez le type de demande.'),
            'sujet.required' => __('Résumez votre demande en quelques mots.'),
            'sujet.min' => __('Sujet trop court.'),
            'description.required' => __('Décrivez le problème : ce que vous faisiez, ce qui s’est passé.'),
            'description.min' => __('Décrivez le problème en quelques phrases.'),
            'corps.required' => __('Écrivez votre message.'),
            'piece.mimes' => __('Pièce jointe : image (PNG, JPEG, WebP) ou PDF.'),
            'piece.max' => __('Pièce jointe trop lourde (:taille maximum).', ['taille' => \App\Support\Taille::lisible(GererTickets::tailleMaxKo())]),
            'piece.uploaded' => __('La pièce jointe n’a pas pu être envoyée : elle dépasse probablement la taille autorisée (:taille).', ['taille' => \App\Support\Taille::lisible(GererTickets::tailleMaxKo())]),
        ];
    }

    private function peutVoir(Utilisateur $u, TicketSupport $t): bool
    {
        return $t->organisation_id === $u->organisation_id && ($u->estAdminOrganisation() || $t->utilisateur_id === $u->id);
    }

    private function autoriser(Utilisateur $u, TicketSupport $t): void
    {
        abort_unless($this->peutVoir($u, $t), 404);
    }
}
