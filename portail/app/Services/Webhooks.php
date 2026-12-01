<?php

namespace App\Services;

use App\Jobs\LivrerWebhook;
use App\Models\Abonnement;
use App\Models\EnvoiWebhook;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Webhooks du portail vers les outils (F-73).
 *
 * Événements :
 *   user.disabled        compte désactivé              → outils souscrits par l'organisation et outils de l'utilisateur
 *   user.enabled         compte réactivé               → idem
 *   user.access_changed  rôle modifié / accès retiré    → outils dont l'accès a changé
 *   subscription.expired délai de grâce écoulé          → outils de l'offre
 *
 * Chaque envoi est enregistré puis livré en file d'attente, signé (HMAC-SHA256), avec nouvelles tentatives.
 */
class Webhooks
{
    public const EVENEMENTS = ['user.disabled', 'user.enabled', 'user.access_changed', 'subscription.expired'];

    /**
     * Enregistre et programme l'envoi d'un événement aux outils indiqués (ceux sans adresse de webhook sont ignorés).
     *
     * @param  Collection<int, Outil>|iterable<Outil>  $outils
     * @return Collection<int, EnvoiWebhook>
     */
    public function publier(string $evenement, array $donnees, iterable $outils, ?string $cleUnicite = null): Collection
    {
        return collect($outils)
            ->filter(fn (Outil $o) => $o->url_webhook && $o->secret_webhook)
            ->unique('id')
            ->map(function (Outil $outil) use ($evenement, $donnees, $cleUnicite) {
                try {
                    $envoi = EnvoiWebhook::create([
                        'identifiant' => (string) Str::uuid(),
                        'outil_id' => $outil->id,
                        'evenement' => $evenement,
                        'donnees_json' => $donnees,
                        'cle_unicite' => $cleUnicite ? "{$cleUnicite}:{$outil->code}" : null,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    return null; // déjà envoyé (événement unique, ex. expiration d'un abonnement)
                }

                LivrerWebhook::dispatch($envoi->id);

                return $envoi;
            })
            ->filter()
            ->values();
    }

    /** Compte désactivé ou réactivé. */
    public function statutUtilisateur(Utilisateur $utilisateur): Collection
    {
        $utilisateur->loadMissing('organisation', 'outils');
        $outils = OutilsSouscritsPourWebhook::organisation($utilisateur->organisation)->merge($utilisateur->outils);

        return $this->publier(
            $utilisateur->statut === 'desactive' ? 'user.disabled' : 'user.enabled',
            ['utilisateur' => $this->utilisateur($utilisateur)],
            $outils,
        );
    }

    /**
     * Rôle ou accès modifié : un envoi par outil dont l'accès a changé, avec le nouveau rôle (null = accès retiré).
     *
     * @param  array<string, string>  $avant  code de l'outil => rôle
     * @param  array<string, string>  $apres
     */
    public function accesModifies(Utilisateur $utilisateur, array $avant, array $apres): Collection
    {
        $modifies = collect(array_unique([...array_keys($avant), ...array_keys($apres)]))
            ->filter(fn (string $code) => ($avant[$code] ?? null) !== ($apres[$code] ?? null));

        return Outil::whereIn('code', $modifies)->get()->flatMap(fn (Outil $outil) => $this->publier(
            'user.access_changed',
            [
                'utilisateur' => $this->utilisateur($utilisateur),
                'role_avant' => $avant[$outil->code] ?? null,
                'role' => $apres[$outil->code] ?? null,
            ],
            [$outil],
        ));
    }

    /** Fin du délai de grâce : outils fermés pour l'organisation (envoyé une seule fois par abonnement et par outil). */
    public function abonnementExpire(Abonnement $abonnement): Collection
    {
        $abonnement->loadMissing('organisation', 'offre.outils');

        return $this->publier(
            'subscription.expired',
            [
                'organisation' => ['code' => $abonnement->organisation->code, 'nom' => $abonnement->organisation->nom],
                'abonnement' => [
                    'id' => $abonnement->id,
                    'offre' => $abonnement->offre->code,
                    'fin_le' => $abonnement->fin_le->toDateString(),
                    'fin_acces' => $abonnement->finAcces()->toDateString(),
                ],
            ],
            $abonnement->offre->outils,
            cleUnicite: "subscription.expired:{$abonnement->id}",
        );
    }

    private function utilisateur(Utilisateur $u): array
    {
        return [
            'id' => $u->id,
            'identifiant_keycloak' => $u->identifiant_keycloak,
            'email' => $u->email,
            'organisation' => $u->organisation->code,
            'statut' => $u->statut,
        ];
    }
}
