<?php

namespace App\Jobs;

use App\Models\Utilisateur;
use App\Services\SynchronisationKeycloak;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Synchronise un utilisateur vers Keycloak, en arrière-plan et avec nouvelles tentatives
 * (Keycloak indisponible quelques instants ne bloque jamais le portail).
 *
 * Unique par utilisateur JUSQU'AU DÉMARRAGE : plusieurs modifications en attente ne donnent qu'une
 * synchronisation (qui lit l'état le plus récent), et une modification faite pendant l'exécution
 * en programme une nouvelle — elle n'est jamais perdue.
 */
class SynchroniserUtilisateurKeycloak implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $utilisateurId)
    {
        // Lancée seulement une fois la transaction de la modification validée
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->utilisateurId;
    }

    /** Délais entre les tentatives : 10 s, 30 s, 2 min, 10 min. */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }

    public function handle(SynchronisationKeycloak $synchronisation): void
    {
        $utilisateur = Utilisateur::find($this->utilisateurId);

        if ($utilisateur) {
            $synchronisation->synchroniser($utilisateur);
        }
    }

    public function failed(?Throwable $erreur): void
    {
        Log::error('Synchronisation Keycloak abandonnée après plusieurs tentatives', [
            'utilisateur' => $this->utilisateurId,
            'erreur' => $erreur?->getMessage(),
        ]);
    }
}
