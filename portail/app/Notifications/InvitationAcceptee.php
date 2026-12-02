<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Notification;

/** Cloche de l'administrateur qui a invité : la personne a activé son compte (F-40). */
class InvitationAcceptee extends Notification
{
    public function __construct(public readonly Utilisateur $invite) {}

    public function via(Utilisateur $destinataire): array
    {
        return ['cloche'];
    }

    public function toCloche(Utilisateur $destinataire): array
    {
        return [
            'type' => 'invitation',
            'titre' => "{$this->invite->nom_complet} a activé son compte",
            'texte' => "{$this->invite->email} peut maintenant utiliser les outils que vous lui avez attribués.",
            'lien' => '/utilisateurs',
        ];
    }
}
