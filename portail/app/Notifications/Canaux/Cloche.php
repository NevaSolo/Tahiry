<?php

namespace App\Notifications\Canaux;

use App\Models\NotificationUtilisateur;
use App\Models\Utilisateur;
use Illuminate\Notifications\Notification;

/**
 * Canal « cloche » (F-40) : enregistre la notification dans l'historique de l'utilisateur.
 *
 * Une notification l'utilise en ajoutant 'cloche' à via() et en définissant
 * toCloche(Utilisateur): array{type: string, titre: string, texte?: ?string, lien?: ?string}.
 * Elle est déclarée synchrone (viaConnections) : la cloche se met à jour même sans travailleur de file.
 */
class Cloche
{
    public function send(Utilisateur $destinataire, Notification $notification): void
    {
        $donnees = $notification->toCloche($destinataire);

        NotificationUtilisateur::create([
            'utilisateur_id' => $destinataire->id,
            'type' => $donnees['type'],
            'titre' => mb_substr($donnees['titre'], 0, 160),
            'texte' => isset($donnees['texte']) ? mb_substr($donnees['texte'], 0, 300) : null,
            'lien' => $donnees['lien'] ?? null,
        ]);
    }
}
