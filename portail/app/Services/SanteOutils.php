<?php

namespace App\Services;

use App\Models\EtatOutil;
use App\Models\IncidentOutil;
use App\Models\Maintenance;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Notifications\EtatOutilChange;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * État des outils (F-14).
 *
 * - Contrôle de santé : GET sur l'adresse de santé de chaque outil (réponse 2xx attendue en moins de 5 s).
 * - Un outil passe « hors ligne » après SEUIL_ECHECS échecs consécutifs (évite les fausses alertes sur un raté réseau).
 * - Passage hors ligne : un incident s'ouvre et l'équipe Tahiry est prévenue ; retour en ligne : l'incident se ferme.
 * - Pendant une maintenance planifiée, ni incident ni alerte (l'arrêt est attendu).
 */
class SanteOutils
{
    public const SEUIL_ECHECS = 2;
    public const DELAI_SECONDES = 5;

    /** Contrôle tous les outils qui ont une adresse de santé (en parallèle). */
    public function verifierTous(): Collection
    {
        $outils = Outil::whereNotNull('url_sante')->where('statut', '!=', 'inactif')->get();
        if ($outils->isEmpty()) {
            return collect();
        }

        $debut = microtime(true);
        $reponses = Http::pool(fn (Pool $pool) => $outils->map(
            fn (Outil $o) => $pool->as($o->code)->timeout(self::DELAI_SECONDES)->connectTimeout(3)->withUserAgent('Tahiry-Supervision/1.0')->get($o->url_sante)
        )->all());
        $duree = (int) round((microtime(true) - $debut) * 1000);

        return $outils->map(fn (Outil $o) => $this->enregistrer($o, $reponses[$o->code] ?? null, $duree));
    }

    /** Contrôle immédiat d'un seul outil (bouton du back-office). */
    public function verifier(Outil $outil): EtatOutil
    {
        $debut = microtime(true);
        try {
            $reponse = Http::timeout(self::DELAI_SECONDES)->connectTimeout(3)->withUserAgent('Tahiry-Supervision/1.0')->get($outil->url_sante);
        } catch (Throwable $e) {
            $reponse = $e;
        }

        return $this->enregistrer($outil, $reponse, (int) round((microtime(true) - $debut) * 1000));
    }

    /** Maintenance en cours ou prochaine (non annulée) de chaque outil, indexée par identifiant d'outil. */
    public function maintenancesParOutil(): Collection
    {
        return Maintenance::aVenirOuEnCours()->get()->groupBy('outil_id')->map->first();
    }

    /** État affiché : maintenance (planifiée en cours ou statut catalogue), sinon le résultat du contrôle. */
    public static function etatAffiche(Outil $outil, ?EtatOutil $etat, ?Maintenance $maintenance): string
    {
        if ($outil->statut === 'maintenance' || $maintenance?->estEnCours()) {
            return 'maintenance';
        }

        return $outil->url_sante ? ($etat?->etat ?? 'inconnu') : 'inconnu';
    }

    private function enregistrer(Outil $outil, Response|Throwable|null $reponse, int $duree): EtatOutil
    {
        $succes = $reponse instanceof Response && $reponse->successful();
        $code = $reponse instanceof Response ? $reponse->status() : null;
        $erreur = match (true) {
            $succes => null,
            $reponse instanceof Response => "HTTP {$code}",
            $reponse instanceof ConnectionException => 'Injoignable (connexion refusée ou délai dépassé)',
            $reponse instanceof Throwable => mb_substr($reponse->getMessage(), 0, 200),
            default => 'Aucune réponse',
        };

        $etat = EtatOutil::firstOrNew(['outil_id' => $outil->id], ['etat' => 'inconnu', 'echecs_consecutifs' => 0]);
        $avant = $etat->etat;
        $echecs = $succes ? 0 : $etat->echecs_consecutifs + 1;
        $nouveau = $succes ? 'en_ligne' : ($echecs >= self::SEUIL_ECHECS ? 'hors_ligne' : ($avant === 'inconnu' ? 'inconnu' : $avant));

        $etat->fill([
            'etat' => $nouveau,
            'code_http' => $code,
            'duree_ms' => $reponse instanceof Response ? (int) round(($reponse->handlerStats()['total_time'] ?? $duree / 1000) * 1000) : null,
            'erreur' => $erreur,
            'echecs_consecutifs' => $echecs,
            'verifie_le' => now(),
            'depuis_le' => $nouveau !== $avant || ! $etat->depuis_le ? now() : $etat->depuis_le,
        ])->save();

        if ($nouveau !== $avant) {
            $this->changement($outil, $avant, $nouveau, $erreur);
        }

        return $etat;
    }

    private function changement(Outil $outil, string $avant, string $nouveau, ?string $erreur): void
    {
        $enMaintenance = Maintenance::where('outil_id', $outil->id)->whereNull('annulee_le')
            ->where('debut_le', '<=', now())->where('fin_le', '>', now())->exists();

        if ($nouveau === 'hors_ligne') {
            if ($enMaintenance) {
                return; // arrêt attendu
            }
            IncidentOutil::create(['outil_id' => $outil->id, 'debut_le' => now(), 'cause' => $erreur]);
            $this->prevenirEquipe(new EtatOutilChange($outil, 'hors_ligne', $erreur));

            return;
        }

        if ($nouveau === 'en_ligne') {
            $incident = IncidentOutil::where('outil_id', $outil->id)->whereNull('fin_le')->latest('debut_le')->first();
            if ($incident) {
                $incident->update(['fin_le' => now()]);
                $this->prevenirEquipe(new EtatOutilChange($outil, 'en_ligne', null, $incident->minutes()));
            }
        }
    }

    private function prevenirEquipe(EtatOutilChange $notification): void
    {
        $equipe = Utilisateur::where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)->where('statut', 'actif')->get();
        if ($equipe->isNotEmpty()) {
            Notification::send($equipe, $notification);
        }
    }

    /** Disponibilité sur les N derniers jours, en pourcentage (à partir des incidents). */
    public static function disponibilite(Outil $outil, int $jours = 30): float
    {
        $depuis = now()->subDays($jours);
        $indisponible = IncidentOutil::where('outil_id', $outil->id)
            ->where(fn ($q) => $q->whereNull('fin_le')->orWhere('fin_le', '>', $depuis))
            ->get()
            ->sum(fn (IncidentOutil $i) => $i->debut_le->max($depuis)->diffInSeconds($i->fin_le ?? now()));

        return round(max(0, 100 - $indisponible / ($jours * 86400) * 100), 2);
    }
}
