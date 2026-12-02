<?php

namespace App\Console\Commands;

use App\Models\EtatOutil;
use App\Services\SanteOutils;
use Illuminate\Console\Command;

/** Contrôle de santé des outils (F-14), planifié chaque minute. */
class VerifierSanteOutils extends Command
{
    protected $signature = 'tahiry:verifier-sante';

    protected $description = 'Vérifie que chaque outil répond sur son adresse de santé';

    public function handle(SanteOutils $sante): int
    {
        $etats = $sante->verifierTous()->load('outil');

        foreach ($etats as $etat) {
            /** @var EtatOutil $etat */
            $this->line(sprintf('%-16s %-10s %s', $etat->outil->code, $etat->etat, $etat->erreur ?? "{$etat->duree_ms} ms"));
        }

        if ($etats->isEmpty()) {
            $this->line('Aucun outil n’a d’adresse de santé.');
        }

        return self::SUCCESS;
    }
}
