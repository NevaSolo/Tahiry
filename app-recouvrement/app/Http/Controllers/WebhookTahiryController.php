<?php

namespace App\Http\Controllers;

use App\Services\Revocations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Réception des webhooks du portail Tahiry (F-73).
 *
 * Contrôles : signature HMAC-SHA256 (« horodatage.corps » avec le secret de l'outil), horodatage récent
 * (5 minutes, contre le rejeu), et identifiant de livraison jamais traité deux fois (le portail réessaie en cas d'échec).
 */
class WebhookTahiryController extends Controller
{
    public function __construct(private readonly Revocations $revocations) {}

    public function recevoir(Request $requete): JsonResponse
    {
        $secret = (string) config('services.portail.secret_webhook');
        $horodatage = (string) $requete->header('X-Tahiry-Horodatage');
        $signature = (string) $requete->header('X-Tahiry-Signature');
        $livraison = (string) $requete->header('X-Tahiry-Livraison');
        $corps = $requete->getContent();

        if ($secret === '' || $horodatage === '' || $signature === '' || $livraison === '') {
            return response()->json(['message' => 'Webhook incomplet ou outil non configuré.'], 400);
        }

        if (! ctype_digit($horodatage) || abs(time() - (int) $horodatage) > config('services.portail.tolerance_webhook')) {
            Log::warning('Webhook refusé : horodatage hors délai', ['livraison' => $livraison]);

            return response()->json(['message' => 'Horodatage hors délai.'], 401);
        }

        $attendue = 'sha256='.hash_hmac('sha256', "{$horodatage}.{$corps}", $secret);

        if (! hash_equals($attendue, $signature)) {
            Log::warning('Webhook refusé : signature invalide', ['livraison' => $livraison, 'ip' => $requete->ip()]);

            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        // Déjà traité (nouvelle tentative du portail après une réponse perdue) : on confirme sans retraiter
        if (! Cache::add("webhook:livraison:{$livraison}", true, now()->addDays(2))) {
            return response()->json(['statut' => 'deja_traite']);
        }

        $message = json_decode($corps, true) ?? [];
        $evenement = $message['evenement'] ?? '';
        $donnees = $message['donnees'] ?? [];
        $sub = $donnees['utilisateur']['identifiant_keycloak'] ?? null;

        match ($evenement) {
            'user.disabled' => $sub && $this->revocations->revoquer($sub, 'compte désactivé'),
            'user.enabled' => $sub && $this->revocations->retablir($sub),
            // Accès à CET outil retiré (role = null) : coupure immédiate ; sinon le nouveau rôle s'appliquera au prochain jeton
            'user.access_changed' => $sub && ($donnees['role'] === null
                ? $this->revocations->revoquer($sub, 'accès à l’outil retiré')
                : $this->revocations->retablir($sub)),
            // Le portail refuse déjà l'accès à chaque page : on se contente de tracer
            'subscription.expired' => null,
            default => Log::notice('Webhook : événement inconnu ignoré', ['evenement' => $evenement]),
        };

        Log::info('Webhook Tahiry reçu', ['evenement' => $evenement, 'livraison' => $livraison, 'utilisateur' => $donnees['utilisateur']['email'] ?? null]);

        return response()->json(['statut' => 'traite']);
    }
}
