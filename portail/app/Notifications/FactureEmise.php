<?php

namespace App\Notifications;

use App\Models\Facture;
use App\Models\Utilisateur;
use Illuminate\Notifications\Notification;

/** Cloche des administrateurs et de la facturation : une nouvelle facture est disponible (F-40). */
class FactureEmise extends Notification
{
    public function __construct(public readonly Facture $facture) {}

    public function via(Utilisateur $destinataire): array
    {
        return ['cloche'];
    }

    public function toCloche(Utilisateur $destinataire): array
    {
        $f = $this->facture;

        return [
            'type' => 'facture',
            'titre' => "Nouvelle facture {$f->numero}",
            'texte' => number_format($f->montant_ttc, 0, ',', ' ').' Ar TTC, à régler avant le '.$f->echeance_le->format('d/m/Y').'.',
            'lien' => '/factures',
        ];
    }
}
