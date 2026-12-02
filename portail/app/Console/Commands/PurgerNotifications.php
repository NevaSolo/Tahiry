<?php

namespace App\Console\Commands;

use App\Models\NotificationUtilisateur;
use Illuminate\Console\Command;

/** Allège l'historique de la cloche : notifications lues de plus de 3 mois, et toutes celles de plus d'un an. */
class PurgerNotifications extends Command
{
    protected $signature = 'tahiry:purger-notifications';

    protected $description = 'Supprime les anciennes notifications de la cloche';

    public function handle(): int
    {
        $lues = NotificationUtilisateur::whereNotNull('lue_le')->where('cree_le', '<', now()->subMonths(3))->delete();
        $anciennes = NotificationUtilisateur::where('cree_le', '<', now()->subYear())->delete();

        $this->info("{$lues} notification(s) lue(s) et {$anciennes} notification(s) de plus d'un an supprimée(s).");

        return self::SUCCESS;
    }
}
