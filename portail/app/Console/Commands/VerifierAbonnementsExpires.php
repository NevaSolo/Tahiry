<?php

namespace App\Console\Commands;

use App\Models\Abonnement;
use App\Services\Webhooks;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Prévient les outils (webhook subscription.expired) quand le délai de grâce d'un abonnement est écoulé.
 * Une seule fois par abonnement et par outil. Planifiée chaque nuit (routes/console.php).
 */
class VerifierAbonnementsExpires extends Command
{
    /** On ne remonte pas au-delà : un abonnement expiré depuis longtemps a déjà été signalé (ou ne concerne plus personne). */
    private const FENETRE_JOURS = 30;

    protected $signature = 'tahiry:verifier-abonnements';

    protected $description = 'Signale aux outils les abonnements dont le délai de grâce est écoulé';

    public function __construct(private readonly Webhooks $webhooks)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $aujourdhui = Carbon::today();
        $signales = 0;

        Abonnement::with('organisation', 'offre.outils')
            ->where('statut', 'actif')
            ->whereDate('fin_le', '<', $aujourdhui)
            ->whereDate('fin_le', '>=', $aujourdhui->copy()->subDays(self::FENETRE_JOURS + 30))
            ->get()
            ->filter(fn (Abonnement $a) => $a->finAcces()->lt($aujourdhui) && $a->finAcces()->gte($aujourdhui->copy()->subDays(self::FENETRE_JOURS)))
            // Un nouvel abonnement a pris le relais : rien n'est fermé
            ->reject(fn (Abonnement $a) => $a->organisation->abonnementEnVigueur !== null)
            ->each(function (Abonnement $a) use (&$signales) {
                $envois = $this->webhooks->abonnementExpire($a);
                if ($envois->isNotEmpty()) {
                    $signales++;
                    $this->info("{$a->organisation->nom} · {$a->offre->nom} · accès fermés depuis le {$a->finAcces()->copy()->addDay()->format('d/m/Y')} · {$envois->count()} outil(s) prévenu(s)");
                }
            });

        $this->line("{$signales} abonnement(s) expiré(s) signalé(s) aux outils.");

        return self::SUCCESS;
    }
}
