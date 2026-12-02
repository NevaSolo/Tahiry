<?php

namespace App\Notifications;

use App\Models\DemandeAbonnement;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail au client : sa demande d'évolution d'abonnement est traitée ou refusée, avec la réponse de l'équipe. */
class DemandeTraitee extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly DemandeAbonnement $demande)
    {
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
        return ['type' => 'demande', 'titre' => $this->objet(), 'texte' => $this->demande->reponse, 'lien' => '/abonnements'];
    }

    public function objet(): string
    {
        $type = mb_strtolower(DemandeAbonnement::LIBELLES_TYPES[$this->demande->type]);

        return $this->demande->statut === 'refusee'
            ? "Votre demande ({$type}) n’a pas pu aboutir"
            : "Votre demande ({$type}) est traitée";
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        $d = $this->demande->loadMissing('organisation');
        $refusee = $d->statut === 'refusee';

        return (new MailMessage)
            ->subject($this->objet())
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], [
                'objet' => $this->objet(),
                'prenom' => $destinataire->prenom,
                'paragraphes' => [
                    'Votre demande du '.$d->cree_le->format('d/m/Y').' pour '.$d->organisation->nom.' '.($refusee ? 'n’a pas pu aboutir.' : 'a été traitée par l’équipe Tahiry.'),
                ],
                'details' => [],
                'encadre' => $d->reponse,
                'bouton' => ['libelle' => 'Voir mon abonnement', 'lien' => route('abonnements.index')],
                'mention' => $refusee
                    ? 'Pour en discuter, répondez à votre conseiller par téléphone ou WhatsApp.'
                    : 'Vous recevez cet e-mail car vous avez fait cette demande.',
            ]);
    }
}
