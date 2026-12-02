<?php

namespace App\Notifications;

use App\Models\Abonnement;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail d'alerte : l'abonnement de l'organisation arrive à échéance (F-31).
 * Envoyé en file d'attente, aux administrateurs et à la facturation.
 */
class EcheanceAbonnement extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Abonnement $abonnement, public readonly int $joursRestants)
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
        $a = $this->abonnement->loadMissing('offre');

        return [
            'type' => 'echeance',
            'titre' => $this->objet(),
            'texte' => "Offre {$a->offre->nom} : fin le {$a->fin_le->format('d/m/Y')}, outils fermés après le {$a->finAcces()->format('d/m/Y')} sans renouvellement.",
            'lien' => '/abonnements',
        ];
    }

    public function objet(): string
    {
        return match (true) {
            $this->joursRestants <= 0 => 'Votre abonnement Tahiry prend fin aujourd’hui',
            $this->joursRestants === 1 => 'Votre abonnement Tahiry prend fin demain',
            default => "Votre abonnement Tahiry prend fin dans {$this->joursRestants} jours",
        };
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        $a = $this->abonnement->loadMissing('offre.outils', 'organisation');

        $donnees = [
            'objet' => $this->objet(),
            'prenom' => $destinataire->prenom,
            'organisation' => $a->organisation->nom,
            'offre' => $a->offre->nom,
            'finLe' => $a->fin_le->format('d/m/Y'),
            'finAcces' => $a->finAcces()->format('d/m/Y'),
            'joursGrace' => $a->jours_grace,
            'joursRestants' => $this->joursRestants,
            'outils' => $a->offre->outils->sortBy('ordre')->pluck('nom')->all(),
            'lien' => route('abonnements.index'),
        ];

        return (new MailMessage)
            ->subject($donnees['objet'])
            ->view(['html' => 'emails.echeance-abonnement', 'text' => 'emails.echeance-abonnement-texte'], $donnees);
    }
}
