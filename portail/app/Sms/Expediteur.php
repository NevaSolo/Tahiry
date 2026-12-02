<?php

namespace App\Sms;

/**
 * Envoi d'un SMS (F-21, F-31), quel que soit le fournisseur.
 *
 * Le pilote est choisi par SMS_PILOTE (config/services.php) :
 * - « journal » (développement, par défaut) : rien n'est envoyé, le SMS est écrit dans storage/logs/sms.log ;
 * - fournisseur réel : à ajouter (une classe qui implémente cette interface) quand il sera choisi.
 */
interface Expediteur
{
    /**
     * @param  string  $numero  numéro international normalisé (+261XXXXXXXXX), voir NumeroMobile
     *
     * @throws \RuntimeException si le fournisseur refuse ou ne répond pas (la file d'attente réessaie)
     */
    public function envoyer(string $numero, string $texte): void;
}
