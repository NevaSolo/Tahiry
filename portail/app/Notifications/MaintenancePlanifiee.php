<?php

namespace App\Notifications;

use App\Models\Maintenance;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Administrateurs des organisations qui utilisent l'outil : une maintenance est planifiée (F-14, F-40). */
class MaintenancePlanifiee extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Maintenance $maintenance)
    {
        $this->afterCommit();
    }

    public function via(Utilisateur $destinataire): array
    {
        return ['mail', 'cloche'];
    }

    public function viaConnections(): array
    {
        return ['cloche' => 'sync'];
    }

    public function periode(): string
    {
        $m = $this->maintenance;
        $memeJour = $m->debut_le->isSameDay($m->fin_le);

        return $memeJour
            ? "le {$m->debut_le->format('d/m/Y')} de {$m->debut_le->format('H\hi')} à {$m->fin_le->format('H\hi')}"
            : "du {$m->debut_le->format('d/m/Y H\hi')} au {$m->fin_le->format('d/m/Y H\hi')}";
    }

    public function objet(): string
    {
        return "Maintenance prévue de {$this->maintenance->outil->nom} ".$this->periode();
    }

    public function toCloche(Utilisateur $destinataire): array
    {
        return ['type' => 'maintenance', 'titre' => $this->objet(), 'texte' => $this->maintenance->message, 'lien' => '/'];
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        $m = $this->maintenance->loadMissing('outil');

        return (new MailMessage)
            ->subject($this->objet())
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], [
                'objet' => $this->objet(),
                'prenom' => $destinataire->prenom,
                'paragraphes' => ["L’outil {$m->outil->nom} sera indisponible {$this->periode()} (heure de Madagascar). Pensez à prévenir les utilisateurs de votre organisation."],
                'details' => [],
                'encadre' => $m->message,
                'bouton' => ['libelle' => 'Ouvrir le portail', 'lien' => route('accueil')],
                'mention' => 'Vous recevez cet e-mail en tant qu’administrateur de votre organisation.',
            ]);
    }
}
