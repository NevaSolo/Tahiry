<?php

namespace App\Notifications;

use App\Models\MessageSupport;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * E-mails de l'assistance (F-41) :
 * - nouveau : à l'équipe Tahiry, une demande vient d'arriver ;
 * - reponse_equipe : au demandeur, l'équipe a répondu ;
 * - reponse_client : à la personne en charge (ou à l'équipe), le client a répondu.
 */
class Support extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly TicketSupport $ticket,
        public readonly string $type,
        public readonly ?MessageSupport $message = null,
    ) {
        $this->afterCommit();
    }

    public function via(Utilisateur $destinataire): array
    {
        return ['mail', 'cloche'];
    }

    /** La cloche est mise à jour immédiatement ; l'e-mail part par la file d'attente. */
    public function viaConnections(): array
    {
        return ['cloche' => 'sync'];
    }

    public function toCloche(Utilisateur $destinataire): array
    {
        $pourEquipe = $this->type !== 'reponse_equipe';

        return [
            'type' => $pourEquipe ? 'equipe' : 'support',
            'titre' => $this->objet(),
            'texte' => Str::limit((string) ($this->message?->corps ?? $this->ticket->messages()->value('corps')), 140),
            'lien' => $pourEquipe ? "/admin/support/{$this->ticket->id}" : "/support/{$this->ticket->id}",
        ];
    }

    public function objet(): string
    {
        $t = $this->ticket->loadMissing('organisation');

        return match ($this->type) {
            'nouveau' => ($t->bloquant ? '[Bloquant] ' : '')."Assistance {$t->reference()} : {$t->sujet} ({$t->organisation->nom})",
            'reponse_equipe' => "Réponse à votre demande {$t->reference()} : {$t->sujet}",
            default => "Le client a répondu : {$t->reference()} ({$t->organisation->nom})",
        };
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        $t = $this->ticket->loadMissing('organisation', 'utilisateur', 'outil');
        $pourEquipe = $this->type !== 'reponse_equipe';
        $texte = $this->message?->corps ?? $t->messages()->value('corps');

        $paragraphes = match ($this->type) {
            'nouveau' => ['Une nouvelle demande d’assistance attend une réponse.'.($t->bloquant ? ' Le client indique que le problème l’empêche de travailler.' : '')],
            'reponse_equipe' => ['L’équipe Tahiry a répondu à votre demande « '.$t->sujet.' ».'],
            default => ['Le client a répondu sur la demande « '.$t->sujet.' ». Elle repasse en attente de réponse.'],
        };

        return (new MailMessage)
            ->subject($this->objet())
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], [
                'objet' => $this->objet(),
                'prenom' => $destinataire->prenom,
                'paragraphes' => $paragraphes,
                'details' => $pourEquipe ? array_filter([
                    'Organisation' => $t->organisation->nom,
                    'Demandeur' => $t->utilisateur ? "{$t->utilisateur->nom_complet} · {$t->utilisateur->email}".($t->utilisateur->telephone ? " · {$t->utilisateur->telephone}" : '') : null,
                    'Catégorie' => TicketSupport::CATEGORIES[$t->categorie] ?? $t->categorie,
                    'Outil' => $t->outil?->nom,
                ]) : [],
                'encadre' => Str::limit((string) $texte, 1200),
                'bouton' => $pourEquipe
                    ? ['libelle' => 'Répondre', 'lien' => route('admin.support.show', $t)]
                    : ['libelle' => 'Voir et répondre', 'lien' => route('support.show', $t)],
                'mention' => $pourEquipe
                    ? 'Vous recevez cet e-mail en tant que membre de l’équipe Tahiry.'
                    : 'Répondez depuis le portail : les réponses à cet e-mail ne sont pas lues.',
            ]);
    }
}
