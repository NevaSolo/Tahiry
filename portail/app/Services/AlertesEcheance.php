<?php

namespace App\Services;

use App\Models\Abonnement;
use App\Models\AlerteEcheance;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Notifications\EcheanceAbonnement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Alertes d'échéance des abonnements (F-31) : à J-30, J-7 et J-1.
 *
 * Une alerte par abonnement et par palier (jamais de doublon, même si la commande est relancée).
 * Rattrapage : si l'envoi du jour J-7 a été manqué (serveur arrêté), il part à la prochaine exécution
 * tant que l'échéance n'est pas passée ; un palier devenu inutile (J-30 alors qu'il reste 5 jours) n'est pas envoyé.
 */
class AlertesEcheance
{
    public const PALIERS = [30, 7, 1];

    /**
     * @return array<int, array{abonnement: Abonnement, palier: int, jours: int, destinataires: int}>
     */
    public function envoyer(): array
    {
        $envois = [];

        Abonnement::with('organisation', 'offre')
            ->where('statut', 'actif')
            ->whereDate('debut_le', '<=', Carbon::today())
            ->whereDate('fin_le', '>=', Carbon::today())
            ->whereDate('fin_le', '<=', Carbon::today()->addDays(max(self::PALIERS)))
            ->get()
            ->each(function (Abonnement $abonnement) use (&$envois) {
                if ($envoi = $this->envoyerPour($abonnement)) {
                    $envois[] = $envoi;
                }
            });

        return $envois;
    }

    /** Palier à alerter aujourd'hui pour cet abonnement, ou null. */
    public function palierApplicable(Abonnement $abonnement): ?int
    {
        $jours = $abonnement->joursRestants();

        if ($jours < 0 || $abonnement->organisation->abonnementEnVigueur?->id !== $abonnement->id) {
            return null;
        }

        // Renouvellement déjà enregistré (abonnement qui prend le relais) : pas d'alerte
        $relais = Abonnement::where('organisation_id', $abonnement->organisation_id)
            ->where('id', '!=', $abonnement->id)
            ->where('statut', 'actif')
            ->whereDate('debut_le', '>', $abonnement->debut_le)
            ->whereDate('debut_le', '<=', $abonnement->fin_le->copy()->addDay())
            ->whereDate('fin_le', '>', $abonnement->fin_le)
            ->exists();

        if ($relais) {
            return null;
        }

        // Le plus petit palier atteint : 20 jours restants → 30 ; 5 → 7 ; 1 ou 0 → 1
        $atteints = array_filter(self::PALIERS, fn (int $p) => $jours <= $p);

        return $atteints === [] ? null : min($atteints);
    }

    private function envoyerPour(Abonnement $abonnement): ?array
    {
        $palier = $this->palierApplicable($abonnement);

        if ($palier === null || AlerteEcheance::where('abonnement_id', $abonnement->id)->where('palier', $palier)->exists()) {
            return null;
        }

        $destinataires = Utilisateur::where('organisation_id', $abonnement->organisation_id)
            ->where('statut', 'actif')
            ->whereIn('role_portail', [Utilisateur::ROLE_ADMIN_ORGANISATION, Utilisateur::ROLE_FACTURATION])
            ->get();

        if ($destinataires->isEmpty()) {
            Log::warning('Alerte d\'échéance : aucun administrateur ni gestionnaire de facturation actif', ['organisation' => $abonnement->organisation_id]);
        }

        // L'enregistrement d'abord : la contrainte d'unicité empêche un double envoi si deux exécutions se chevauchent
        try {
            AlerteEcheance::create([
                'abonnement_id' => $abonnement->id,
                'palier' => $palier,
                'jours_restants' => $abonnement->joursRestants(),
                'destinataires' => $destinataires->count(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        Notification::send($destinataires, new EcheanceAbonnement($abonnement, $abonnement->joursRestants()));

        JournalAudit::consigner('alerte_echeance', null, $abonnement, apres: [
            'palier' => $palier,
            'jours_restants' => $abonnement->joursRestants(),
            'destinataires' => $destinataires->pluck('email')->all(),
        ]);

        return ['abonnement' => $abonnement, 'palier' => $palier, 'jours' => $abonnement->joursRestants(), 'destinataires' => $destinataires->count()];
    }
}
