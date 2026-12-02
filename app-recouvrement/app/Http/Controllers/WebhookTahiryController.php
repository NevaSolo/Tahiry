<?php

namespace App\Http\Controllers;

use App\Services\Revocations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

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

        $message = json_decode($corps, true);
        $evenement = is_array($message) ? (string) ($message['evenement'] ?? '') : '';
        $donnees = is_array($message) && is_array($message['donnees'] ?? null) ? $message['donnees'] : [];
        $sub = $donnees['utilisateur']['identifiant_keycloak'] ?? null;

        // Message signé mais incomplet : refusé AVANT d'être marqué comme traité, pour ne perdre aucune révocation
        if ($erreur = $this->erreurDeContenu($message, $evenement, $donnees, $sub)) {
            Log::warning('Webhook refusé : contenu invalide', ['livraison' => $livraison, 'evenement' => $evenement, 'erreur' => $erreur]);

            return response()->json(['message' => $erreur], 422);
        }

        // Déjà traité (nouvelle tentative du portail après une réponse perdue) : on confirme sans retraiter
        $cleLivraison = "webhook:livraison:{$livraison}";
        if (! Cache::add($cleLivraison, true, now()->addDays(2))) {
            return response()->json(['statut' => 'deja_traite']);
        }

        try {
            match ($evenement) {
                'user.disabled' => $this->revocations->revoquer($sub, 'compte désactivé'),
                'user.enabled' => $this->revocations->retablir($sub),
                // Accès à CET outil retiré (role = null) : coupure immédiate ; sinon le nouveau rôle s'appliquera au prochain jeton
                'user.access_changed' => $donnees['role'] === null
                    ? $this->revocations->revoquer($sub, 'accès à l’outil retiré')
                    : $this->revocations->retablir($sub),
                // Le portail refuse déjà l'accès à chaque page : on se contente de tracer
                'subscription.expired' => null,
                default => Log::notice('Webhook : événement inconnu ignoré', ['evenement' => $evenement]),
            };
        } catch (Throwable $e) {
            // Échec du traitement : la livraison n'est pas marquée, la nouvelle tentative du portail sera traitée
            Cache::forget($cleLivraison);

            throw $e;
        }

        Log::info('Webhook Tahiry reçu', ['evenement' => $evenement, 'livraison' => $livraison, 'utilisateur' => $donnees['utilisateur']['email'] ?? null]);

        return response()->json(['statut' => 'traite']);
    }

    /** Raison du refus d'un message dont la signature est valide mais le contenu inexploitable, sinon null. */
    private function erreurDeContenu(mixed $message, string $evenement, array $donnees, mixed $sub): ?string
    {
        if (! is_array($message)) {
            return 'Corps JSON invalide.';
        }

        $evenementsUtilisateur = ['user.disabled', 'user.enabled', 'user.access_changed'];

        if (in_array($evenement, $evenementsUtilisateur, true) && (! is_string($sub) || $sub === '')) {
            return 'Identifiant Keycloak de l’utilisateur manquant.';
        }

        if ($evenement === 'user.access_changed' && ! array_key_exists('role', $donnees)) {
            return 'Rôle manquant pour user.access_changed.';
        }

        return null;
    }
}
