<?php

namespace App\Actions\Support;

use App\Models\JournalAudit;
use App\Models\MessageSupport;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use App\Notifications\Support;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Assistance (F-41).
 *
 * Cycle : ouvert (attend l'équipe) → en cours → attente client (l'équipe a répondu) → résolu.
 * Un message du client rouvre la demande (statut « ouvert ») ; une réponse de l'équipe la passe en « attente client ».
 * E-mails : nouvelle demande → équipe ; réponse de l'équipe → demandeur ; réponse du client → personne en charge (ou équipe).
 */
class GererTickets
{
    public const TYPES_PIECES = 'png,jpg,jpeg,webp,pdf';
    public const TAILLE_MAX_KO = 5120;

    /** Limite réellement acceptée : celle de l'application, bornée par celle de PHP. */
    public static function tailleMaxKo(): int
    {
        return \App\Support\LimiteEnvoi::ko(self::TAILLE_MAX_KO);
    }

    public function creer(Utilisateur $auteur, array $donnees, ?UploadedFile $piece): TicketSupport
    {
        $ticket = DB::transaction(function () use ($auteur, $donnees, $piece) {
            $ticket = TicketSupport::create([
                'organisation_id' => $auteur->organisation_id,
                'utilisateur_id' => $auteur->id,
                'outil_id' => $donnees['outil_id'] ?? null,
                'categorie' => $donnees['categorie'],
                'sujet' => $donnees['sujet'],
                'bloquant' => (bool) ($donnees['bloquant'] ?? false),
                'dernier_message_le' => now(),
            ]);
            $this->ajouterMessage($ticket, $auteur, $donnees['description'], $piece, equipe: false);

            return $ticket;
        });

        JournalAudit::consigner('ticket_support_cree', $auteur, $ticket, apres: ['reference' => $ticket->reference(), 'categorie' => $ticket->categorie]);
        Notification::send($this->equipe(), new Support($ticket, 'nouveau'));

        return $ticket;
    }

    /** Réponse ou note interne. */
    public function repondre(TicketSupport $ticket, Utilisateur $auteur, string $corps, ?UploadedFile $piece, bool $equipe = false, bool $interne = false): MessageSupport
    {
        $interne = $equipe && $interne;

        $message = DB::transaction(function () use ($ticket, $auteur, $corps, $piece, $equipe, $interne) {
            $message = $this->ajouterMessage($ticket, $auteur, $corps, $piece, $equipe, $interne);

            if (! $interne) {
                $ticket->fill([
                    'statut' => $equipe ? 'attente_client' : 'ouvert',
                    'dernier_message_le' => now(),
                    'resolu_le' => null,
                ]);
                // Répondre à une demande non attribuée = la prendre en charge
                if ($equipe && ! $ticket->assignee_a) {
                    $ticket->assignee_a = $auteur->id;
                }
                $ticket->save();
            }

            return $message;
        });

        if (! $interne) {
            if ($equipe) {
                $ticket->utilisateur?->statut === 'actif' && $ticket->utilisateur->notify(new Support($ticket, 'reponse_equipe', $message));
            } else {
                $destinataires = $ticket->assignee?->statut === 'actif' ? collect([$ticket->assignee]) : $this->equipe();
                Notification::send($destinataires, new Support($ticket, 'reponse_client', $message));
            }
        }

        return $message;
    }

    /** Changement de statut ou de prise en charge (équipe), ou « ma demande est résolue » (client). */
    public function mettreAJour(TicketSupport $ticket, Utilisateur $acteur, array $donnees): void
    {
        $avant = $ticket->only(['statut', 'assignee_a']);
        $ticket->fill(array_intersect_key($donnees, array_flip(['statut', 'assignee_a'])));

        if ($ticket->statut === 'resolu' && $avant['statut'] !== 'resolu') {
            $ticket->resolu_le = now();
        } elseif ($ticket->statut !== 'resolu') {
            $ticket->resolu_le = null;
        }
        $ticket->save();

        if ($ticket->only(['statut', 'assignee_a']) !== $avant) {
            JournalAudit::consigner('ticket_support_suivi', $acteur, $ticket, $avant, $ticket->only(['statut', 'assignee_a']) + ['reference' => $ticket->reference()]);
        }
    }

    private function ajouterMessage(TicketSupport $ticket, Utilisateur $auteur, string $corps, ?UploadedFile $piece, bool $equipe, bool $interne = false): MessageSupport
    {
        $fichier = $piece ? [
            'chemin_piece' => $piece->storeAs("support/{$ticket->id}", Str::uuid().'.'.$piece->extension(), 'local'),
            'nom_piece' => mb_substr($piece->getClientOriginalName(), 0, 200),
            'type_piece' => $piece->getMimeType(),
            'taille_piece' => $piece->getSize(),
        ] : [];

        return $ticket->messages()->create([
            'utilisateur_id' => $auteur->id,
            'de_l_equipe' => $equipe,
            'interne' => $interne,
            'corps' => $corps,
        ] + $fichier);
    }

    private function equipe()
    {
        return Utilisateur::where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)->where('statut', 'actif')->get();
    }
}
