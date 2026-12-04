<?php

namespace App\Jobs;

use App\Console\Commands\VerifierInstallation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Battement de la file d'attente : posé par le planificateur, exécuté par le worker (contrôlé par tahiry:verifier-installation). */
class BattementFile implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put(VerifierInstallation::BATTEMENT_FILE, time(), now()->addDay());
    }
}
