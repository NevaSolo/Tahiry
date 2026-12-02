<?php

namespace App\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Pilote de développement : aucun SMS ne part, chacun est écrit dans storage/logs/sms.log
 * (numéro, texte, nombre de segments), comme Mailpit pour les e-mails.
 */
class PiloteJournal implements Expediteur
{
    public function __construct(private readonly string $expediteur) {}

    public function envoyer(string $numero, string $texte): void
    {
        Log::channel('sms')->info("SMS de {$this->expediteur} vers {$numero}", [
            'texte' => $texte,
            'caracteres' => mb_strlen($texte),
            'segments' => TexteSms::segments($texte),
            'encodage' => TexteSms::estGsm7($texte) ? 'GSM-7' : 'UCS-2',
        ]);
    }
}
