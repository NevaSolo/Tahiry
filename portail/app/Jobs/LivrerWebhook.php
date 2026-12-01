<?php

namespace App\Jobs;

use App\Models\EnvoiWebhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Livre un webhook à un outil (F-73).
 *
 * Requête POST JSON avec les en-têtes :
 *   X-Tahiry-Evenement   ex. user.disabled
 *   X-Tahiry-Livraison   identifiant unique de l'envoi (le même à chaque nouvelle tentative : l'outil ignore les doublons)
 *   X-Tahiry-Horodatage  secondes Unix (l'outil refuse les messages trop anciens)
 *   X-Tahiry-Signature   sha256=HMAC-SHA256(secret de l'outil, « horodatage.corps »)
 *
 * Réponse 2xx : livré. Sinon : nouvelle tentative après 1 min, 5 min, 30 min, 2 h, 6 h, puis abandon.
 */
class LivrerWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 30;

    public function __construct(public readonly int $envoiId)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [60, 300, 1800, 7200, 21600];
    }

    public function handle(): void
    {
        $envoi = EnvoiWebhook::with('outil')->find($this->envoiId);

        if (! $envoi || $envoi->statut === 'livre' || ! $envoi->outil?->url_webhook) {
            return;
        }

        $corps = json_encode([
            'evenement' => $envoi->evenement,
            'livraison' => $envoi->identifiant,
            'emis_le' => $envoi->cree_le?->toIso8601String(),
            'donnees' => $envoi->donnees_json,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $horodatage = (string) time();
        $signature = 'sha256='.hash_hmac('sha256', "{$horodatage}.{$corps}", $envoi->outil->secret_webhook);
        $envoi->increment('tentatives');

        try {
            $reponse = Http::withHeaders([
                'X-Tahiry-Evenement' => $envoi->evenement,
                'X-Tahiry-Livraison' => $envoi->identifiant,
                'X-Tahiry-Horodatage' => $horodatage,
                'X-Tahiry-Signature' => $signature,
                'User-Agent' => 'Tahiry-Webhooks/1.0',
            ])
                ->withBody($corps, 'application/json')
                ->timeout(10)
                ->post($envoi->outil->url_webhook);
        } catch (Throwable $e) {
            $envoi->update(['dernier_code_http' => null, 'derniere_erreur' => mb_substr($e->getMessage(), 0, 500)]);
            throw new RuntimeException("Webhook {$envoi->identifiant} : outil injoignable", previous: $e);
        }

        $envoi->update(['dernier_code_http' => $reponse->status()]);

        if (! $reponse->successful()) {
            $envoi->update(['derniere_erreur' => mb_substr($reponse->body(), 0, 500) ?: 'HTTP '.$reponse->status()]);
            throw new RuntimeException("Webhook {$envoi->identifiant} : réponse HTTP {$reponse->status()}");
        }

        $envoi->update(['statut' => 'livre', 'livre_le' => now(), 'derniere_erreur' => null]);
    }

    public function failed(?Throwable $erreur): void
    {
        $envoi = EnvoiWebhook::find($this->envoiId);
        $envoi?->update(['statut' => 'abandonne']);

        Log::error('Webhook abandonné après plusieurs tentatives', [
            'envoi' => $envoi?->identifiant,
            'evenement' => $envoi?->evenement,
            'outil' => $envoi?->outil_id,
            'erreur' => $erreur?->getMessage(),
        ]);
    }
}
