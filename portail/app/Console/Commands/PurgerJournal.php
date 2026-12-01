<?php

namespace App\Console\Commands;

use App\Models\JournalAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Supprime les entrées du journal d'audit de plus de 12 mois (durée de conservation du cahier des charges).
 * Le journal n'est jamais modifié ni supprimé autrement. Planifiée chaque mois (routes/console.php).
 */
class PurgerJournal extends Command
{
    public const CONSERVATION_MOIS = 12;

    protected $signature = 'tahiry:purger-journal';

    protected $description = 'Supprime les entrées du journal d\'audit de plus de 12 mois';

    public function handle(): int
    {
        $limite = Carbon::now()->subMonths(self::CONSERVATION_MOIS);

        // Requête directe : le modèle refuse volontairement toute suppression unitaire
        $supprimees = JournalAudit::query()->where('cree_le', '<', $limite)->delete();

        $this->info("{$supprimees} entrée(s) antérieure(s) au {$limite->format('d/m/Y')} supprimée(s).");

        return self::SUCCESS;
    }
}
