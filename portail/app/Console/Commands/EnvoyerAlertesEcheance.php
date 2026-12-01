<?php

namespace App\Console\Commands;

use App\Services\AlertesEcheance;
use Illuminate\Console\Command;

/**
 * Envoie les alertes d'échéance du jour (J-30, J-7, J-1). Planifiée chaque matin (routes/console.php).
 * Sans doublon : peut être relancée sans risque.
 */
class EnvoyerAlertesEcheance extends Command
{
    protected $signature = 'tahiry:alertes-echeance';

    protected $description = 'Envoie les alertes d\'échéance des abonnements (J-30, J-7, J-1)';

    public function handle(AlertesEcheance $alertes): int
    {
        $envois = $alertes->envoyer();

        foreach ($envois as $e) {
            $this->info(sprintf(
                '%s · %s · fin le %s (J-%d, palier J-%d) · %d destinataire(s)',
                $e['abonnement']->organisation->nom,
                $e['abonnement']->offre->nom,
                $e['abonnement']->fin_le->format('d/m/Y'),
                $e['jours'],
                $e['palier'],
                $e['destinataires'],
            ));
        }

        $this->line(count($envois).' alerte(s) envoyée(s).');

        return self::SUCCESS;
    }
}
