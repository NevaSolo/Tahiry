<?php

namespace App\Actions\Utilisateurs;

use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Services\Webhooks;
use Illuminate\Validation\ValidationException;

/**
 * Désactivation et réactivation d'un compte (F-23).
 *
 * La désactivation est immédiate dans le portail (VerifierCompteActif) et dans les outils
 * (ils vérifient les droits auprès du portail à chaque page). Le compte Keycloak est ensuite
 * désactivé et ses sessions fermées par la synchronisation (SynchroniserUtilisateurKeycloak).
 */
class ChangerStatutUtilisateur
{
    public function desactiver(Utilisateur $acteur, Utilisateur $cible): void
    {
        if ($acteur->is($cible)) {
            throw ValidationException::withMessages(['statut' => __('Vous ne pouvez pas désactiver votre propre compte.')]);
        }

        if ($cible->statut === 'invite') {
            throw ValidationException::withMessages(['statut' => __("Ce compte n'a pas encore accepté son invitation : annulez plutôt l'invitation.")]);
        }

        if ($cible->role_portail === Utilisateur::ROLE_ADMIN_ORGANISATION && $this->autresAdministrateursActifs($cible) === 0) {
            throw ValidationException::withMessages(['statut' => __("L'organisation doit garder au moins un administrateur actif.")]);
        }

        if ($cible->statut === 'desactive') {
            return;
        }

        $avant = $cible->statut;
        $cible->update(['statut' => 'desactive']);

        JournalAudit::consigner('utilisateur_desactive', $acteur, $cible, ['statut' => $avant], ['statut' => 'desactive']);

        // Désactive le compte Keycloak et ferme ses sessions ; prévient les outils (webhook user.disabled)
        SynchroniserUtilisateurKeycloak::dispatch($cible->id);
        app(Webhooks::class)->statutUtilisateur($cible);
    }

    public function reactiver(Utilisateur $acteur, Utilisateur $cible): void
    {
        if ($cible->statut === 'actif') {
            return;
        }

        if ($cible->statut === 'invite') {
            throw ValidationException::withMessages(['statut' => __("Ce compte n'a pas encore accepté son invitation : renvoyez-la si besoin.")]);
        }

        $limite = $cible->organisation->abonnementEnVigueur?->limiteUtilisateurs();
        $actifs = Utilisateur::where('organisation_id', $cible->organisation_id)->where('statut', 'actif')->count();

        if ($limite !== null && $actifs >= $limite) {
            throw ValidationException::withMessages([
                'statut' => __('Votre abonnement est limité à :limite utilisateurs actifs. Désactivez un compte ou augmentez votre offre.', ['limite' => $limite]),
            ]);
        }

        $avant = $cible->statut;
        $cible->update(['statut' => 'actif']);

        JournalAudit::consigner('utilisateur_reactive', $acteur, $cible, ['statut' => $avant], ['statut' => 'actif']);
        SynchroniserUtilisateurKeycloak::dispatch($cible->id);
        app(Webhooks::class)->statutUtilisateur($cible);
    }

    private function autresAdministrateursActifs(Utilisateur $cible): int
    {
        return Utilisateur::where('organisation_id', $cible->organisation_id)
            ->where('id', '!=', $cible->id)
            ->where('role_portail', Utilisateur::ROLE_ADMIN_ORGANISATION)
            ->where('statut', 'actif')
            ->count();
    }
}
