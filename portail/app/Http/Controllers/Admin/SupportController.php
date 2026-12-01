<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Support\GererTickets;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SupportController as SupportClient;
use App\Models\MessageSupport;
use App\Models\Organisation;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Assistance côté équipe Tahiry (F-41) : file des demandes, réponses, notes internes, prise en charge. */
class SupportController extends Controller
{
    public function index(Request $requete): Response
    {
        $filtres = $requete->validate([
            'statut' => ['nullable', 'string', 'max:20'],
            'assignee' => ['nullable', 'string', 'max:20'],
            'organisation' => ['nullable', 'integer'],
        ]);
        $acteur = $requete->user();

        $tickets = TicketSupport::with(['organisation:id,nom', 'utilisateur:id,prenom,nom', 'outil:id,nom', 'assignee:id,prenom,nom'])
            ->when($filtres['statut'] ?? 'a_traiter', fn (Builder $q, $s) => match ($s) {
                'a_traiter' => $q->whereIn('statut', TicketSupport::STATUTS_A_TRAITER),
                'tous' => $q,
                default => $q->where('statut', $s),
            })
            ->when($filtres['assignee'] ?? null, fn (Builder $q, $a) => match ($a) {
                'moi' => $q->where('assignee_a', $acteur->id),
                'personne' => $q->whereNull('assignee_a'),
                default => $q->where('assignee_a', (int) $a),
            })
            ->when($filtres['organisation'] ?? null, fn ($q, $id) => $q->where('organisation_id', $id))
            // Bloquants d'abord, puis la plus ancienne attente
            ->orderByRaw("CASE WHEN statut = 'ouvert' THEN 0 WHEN statut = 'en_cours' THEN 1 ELSE 2 END")
            ->orderByDesc('bloquant')
            ->orderBy('dernier_message_le')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (TicketSupport $t) => SupportClient::resume($t) + [
                'organisation' => ['id' => $t->organisation_id, 'nom' => $t->organisation?->nom],
                'assignee' => $t->assignee?->nom_complet,
            ]);

        return Inertia::render('Admin/Support/Index', [
            'tickets' => $tickets,
            'filtres' => ['statut' => $filtres['statut'] ?? 'a_traiter', 'assignee' => $filtres['assignee'] ?? null, 'organisation' => $filtres['organisation'] ?? null],
            'compteurs' => [
                'ouverts' => TicketSupport::where('statut', 'ouvert')->count(),
                'bloquants' => TicketSupport::whereIn('statut', TicketSupport::STATUTS_A_TRAITER)->where('bloquant', true)->count(),
                'enAttenteClient' => TicketSupport::where('statut', 'attente_client')->count(),
            ],
            'organisations' => Organisation::whereHas('tickets')->orderBy('nom')->get(['id', 'nom']),
            'equipe' => $this->equipe($acteur),
        ]);
    }

    public function show(Request $requete, TicketSupport $ticket): Response
    {
        $ticket->load(['organisation:id,nom,code', 'utilisateur:id,prenom,nom,email,telephone,role_portail', 'outil:id,nom', 'assignee:id,prenom,nom', 'messages.auteur:id,prenom,nom']);

        return Inertia::render('Admin/Support/Show', [
            'ticket' => SupportClient::resume($ticket) + [
                'organisation' => ['id' => $ticket->organisation_id, 'nom' => $ticket->organisation?->nom],
                'demandeur' => $ticket->utilisateur ? [
                    'nom' => $ticket->utilisateur->nom_complet, 'email' => $ticket->utilisateur->email,
                    'telephone' => $ticket->utilisateur->telephone, 'rolePortail' => $ticket->utilisateur->role_portail,
                ] : null,
                'assigneeId' => $ticket->assignee_a,
            ],
            'messages' => $ticket->messages->map(fn (MessageSupport $m) => SupportClient::message($m))->values(),
            'statuts' => TicketSupport::STATUTS,
            'equipe' => $this->equipe($requete->user()),
            'contraintesPiece' => ['types' => GererTickets::TYPES_PIECES, 'tailleMaxKo' => GererTickets::TAILLE_MAX_KO],
        ]);
    }

    public function repondre(Request $requete, TicketSupport $ticket, GererTickets $tickets): RedirectResponse
    {
        $donnees = $requete->validate([
            'corps' => ['required', 'string', 'max:5000'],
            'piece' => SupportClient::reglePiece(),
            'interne' => ['boolean'],
        ], SupportClient::messages());

        $interne = (bool) ($donnees['interne'] ?? false);
        $tickets->repondre($ticket, $requete->user(), $donnees['corps'], $requete->file('piece'), equipe: true, interne: $interne);

        return back()->with('succes', $interne ? 'Note interne ajoutée (invisible du client).' : 'Réponse envoyée : le demandeur est prévenu par e-mail.');
    }

    public function mettreAJour(Request $requete, TicketSupport $ticket, GererTickets $tickets): RedirectResponse
    {
        $donnees = $requete->validate([
            'statut' => ['sometimes', 'required', Rule::in(TicketSupport::STATUTS)],
            'assignee_a' => ['sometimes', 'nullable', Rule::exists('utilisateurs', 'id')->where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)],
        ]);
        $tickets->mettreAJour($ticket, $requete->user(), $donnees);

        return back()->with('succes', "Demande {$ticket->reference()} mise à jour.");
    }

    private function equipe(Utilisateur $acteur): array
    {
        return Utilisateur::where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)->where('statut', 'actif')->orderBy('prenom')->get()
            ->map(fn (Utilisateur $u) => ['id' => $u->id, 'nom' => $u->nom_complet, 'moi' => $u->id === $acteur->id])->all();
    }
}
