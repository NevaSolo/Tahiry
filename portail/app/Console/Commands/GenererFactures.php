<?php

namespace App\Console\Commands;

use App\Services\Facturation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Émet les factures du mois pour tous les abonnements actifs (sans doublon si relancée).
 * Planifiée le 1er de chaque mois (routes/console.php).
 *
 *   php artisan tahiry:generer-factures            mois en cours
 *   php artisan tahiry:generer-factures 2026-11    mois donné
 */
class GenererFactures extends Command
{
    protected $signature = 'tahiry:generer-factures {mois? : mois au format AAAA-MM (par défaut : mois en cours)}';

    protected $description = 'Émet les factures d\'abonnement du mois';

    public function handle(Facturation $facturation): int
    {
        $saisie = $this->argument('mois');

        if ($saisie && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $saisie)) {
            $this->error('Mois invalide : utilisez le format AAAA-MM (ex. 2026-11).');

            return self::INVALID;
        }

        $mois = $saisie ? Carbon::createFromFormat('Y-m-d', $saisie.'-01')->startOfDay() : Carbon::today()->startOfMonth();
        $resultat = $facturation->facturerTous($mois);

        foreach ($resultat['creees'] as $f) {
            $this->info(sprintf('%s · %s · %s Ar TTC · échéance %s', $f->numero, $f->client_json['nom'], number_format($f->montant_ttc, 0, ',', ' '), $f->echeance_le->format('d/m/Y')));
        }

        $this->line(sprintf('%s : %d facture(s) émise(s), %d déjà existante(s).', $mois->format('m/Y'), count($resultat['creees']), $resultat['existantes']));

        if (config('tahiry.editeur.fictif')) {
            $this->warn('Attention : coordonnées de l\'éditeur FICTIVES (config/tahiry.php). Ne pas envoyer ces factures à un client.');
        }

        return self::SUCCESS;
    }
}
