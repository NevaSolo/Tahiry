<?php

namespace App\Notifications;

use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail à l'équipe Tahiry : une organisation a envoyé une demande (démonstration ou évolution d'abonnement). */
class NouvelleDemande extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly DemandeDemo|DemandeAbonnement $demande)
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
        $demo = $this->demande instanceof DemandeDemo;

        return [
            'type' => 'equipe',
            'titre' => $this->objet(),
            'texte' => $this->demande->message,
            'lien' => '/admin/demandes?'.http_build_query(['onglet' => $demo ? 'demos' : 'abonnement', 'demande' => $this->demande->id]),
        ];
    }

    public function objet(): string
    {
        $d = $this->demande->loadMissing('organisation', 'outil');
        $sujet = $d instanceof DemandeDemo
            ? "Démonstration de « {$d->outil->nom} »"
            : DemandeAbonnement::LIBELLES_TYPES[$d->type];

        return "Nouvelle demande : {$sujet} ({$d->organisation->nom})";
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        $d = $this->demande->loadMissing('organisation', 'utilisateur', 'outil');
        $demo = $d instanceof DemandeDemo;
        $demo || $d->loadMissing('offre');

        $details = array_filter([
            'Organisation' => $d->organisation->nom,
            'Demandeur' => $d->utilisateur ? trim("{$d->utilisateur->nom_complet} · {$d->utilisateur->email}".($d->utilisateur->telephone ? " · {$d->utilisateur->telephone}" : '')) : null,
            'Demande' => $demo ? "Démonstration de « {$d->outil->nom} »" : DemandeAbonnement::LIBELLES_TYPES[$d->type],
            'Outil' => ! $demo ? $d->outil?->nom : null,
            'Offre souhaitée' => ! $demo ? $d->offre?->nom : null,
            'Utilisateurs en plus' => ! $demo && $d->nombre_utilisateurs ? (string) $d->nombre_utilisateurs : null,
            'Message' => $d->message,
        ]);

        return (new MailMessage)
            ->subject($this->objet())
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], [
                'objet' => $this->objet(),
                'prenom' => $destinataire->prenom,
                'paragraphes' => ['Une nouvelle demande attend une prise en charge. Le client a été informé qu’un conseiller le recontacte sous 24 h ouvrées.'],
                'details' => $details,
                'encadre' => null,
                'bouton' => ['libelle' => 'Prendre en charge', 'lien' => route('admin.demandes.index', ['onglet' => $demo ? 'demos' : 'abonnement', 'demande' => $d->id])],
                'mention' => 'Vous recevez cet e-mail en tant que membre de l’équipe Tahiry.',
            ]);
    }
}
