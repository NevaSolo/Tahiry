<?php

namespace App\Console\Commands;

use App\Services\DiffusionAnnonces;
use Illuminate\Console\Command;

/** Envoie dans la cloche les annonces programmées dont l'heure de début est arrivée (F-15). */
class DiffuserAnnonces extends Command
{
    protected $signature = 'tahiry:diffuser-annonces';

    protected $description = 'Diffuse dans la cloche les annonces programmées arrivées à leur heure';

    public function handle(DiffusionAnnonces $diffusion): int
    {
        $this->info($diffusion->diffuserEnAttente().' notification(s) d’annonce envoyée(s).');

        return self::SUCCESS;
    }
}
