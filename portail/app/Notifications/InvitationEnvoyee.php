<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * SMS d'invitation (F-21), en complément de l'e-mail Keycloak.
 *
 * Le lien « choisir mon mot de passe » est créé et envoyé par Keycloak, par e-mail uniquement : le portail ne le
 * connaît pas. Le SMS prévient donc la personne et l'invite à ouvrir cet e-mail (adresse masquée).
 * Envoyé seulement si l'invité a un mobile malgache valide.
 */
class InvitationEnvoyee extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    public function via(Utilisateur $destinataire): array
    {
        return $destinataire->peutRecevoirSms() ? ['sms'] : [];
    }

    public function toSms(Utilisateur $destinataire): string
    {
        $organisation = $destinataire->loadMissing('organisation')->organisation->nom;
        $heures = intdiv((int) config('services.keycloak.duree_invitation'), 3600);

        return "Tahiry : {$organisation} vous invite. Ouvrez l'e-mail envoyé à "
            .self::masquer($destinataire->email)." pour choisir votre mot de passe (lien valable {$heures} h).";
    }

    /** « tiana@exemple.mg » → « t***@exemple.mg » : l'adresse n'est pas révélée si le numéro est erroné. */
    public static function masquer(string $email): string
    {
        [$local, $domaine] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domaine;
    }
}
