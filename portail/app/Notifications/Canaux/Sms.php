<?php

namespace App\Notifications\Canaux;

use App\Models\Utilisateur;
use App\Sms\Expediteur;
use Illuminate\Notifications\Notification;

/**
 * Canal « sms » des notifications (F-21, F-31).
 *
 * Une notification l'utilise en ajoutant 'sms' à via() et en définissant toSms(Utilisateur): string.
 * Le numéro vient de Utilisateur::routeNotificationForSms() : sans mobile malgache valide, rien n'est envoyé.
 * Ajouter 'sms' à via() seulement si Utilisateur::peutRecevoirSms() : la notification n'est alors pas mise en file pour rien.
 */
class Sms
{
    public function __construct(private readonly Expediteur $expediteur) {}

    public function send(Utilisateur $destinataire, Notification $notification): void
    {
        $numero = $destinataire->routeNotificationFor('sms', $notification);

        if (! $numero) {
            return;
        }

        $this->expediteur->envoyer($numero, $notification->toSms($destinataire));
    }
}
