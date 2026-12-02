<?php

namespace App\Notifications;

use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Équipe Tahiry : un outil vient de tomber, ou est rétabli (F-14). */
class EtatOutilChange extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Outil $outil,
        public readonly string $etat,
        public readonly ?string $cause = null,
        public readonly ?int $minutes = null,
    ) {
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

    public function objet(): string
    {
        return $this->etat === 'hors_ligne'
            ? "{$this->outil->nom} est indisponible"
            : "{$this->outil->nom} est rétabli";
    }

    private function texte(): string
    {
        return $this->etat === 'hors_ligne'
            ? "Le contrôle de santé échoue depuis plusieurs minutes : {$this->cause}."
            : "Indisponibilité d’environ {$this->minutes} minute(s).";
    }

    public function toCloche(Utilisateur $destinataire): array
    {
        return ['type' => 'maintenance', 'titre' => $this->objet(), 'texte' => $this->texte(), 'lien' => '/admin/supervision'];
    }

    public function toMail(Utilisateur $destinataire): MailMessage
    {
        return (new MailMessage)
            ->subject(($this->etat === 'hors_ligne' ? '[Alerte] ' : '[Rétabli] ').$this->objet())
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], [
                'objet' => $this->objet(),
                'prenom' => $destinataire->prenom,
                'paragraphes' => [$this->texte()],
                'details' => array_filter(['Outil' => $this->outil->nom, 'Adresse de santé' => $this->outil->url_sante]),
                'encadre' => null,
                'bouton' => ['libelle' => 'Ouvrir la supervision', 'lien' => route('admin.supervision.index')],
                'mention' => 'Vous recevez cet e-mail en tant que membre de l’équipe Tahiry.',
            ]);
    }
}
