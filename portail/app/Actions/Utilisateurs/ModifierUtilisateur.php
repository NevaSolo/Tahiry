<?php

namespace App\Actions\Utilisateurs;

use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\JournalAudit;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\Webhooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modifie le rôle portail et les accès aux outils d'un utilisateur (F-22).
 *
 * Règles :
 * - seuls les outils inclus dans l'abonnement en vigueur peuvent être attribués ;
 * - le rôle choisi doit exister dans l'outil (catalogue, colonne roles_json) ;
 * - un administrateur ne peut pas retirer son propre rôle d'administrateur ;
 * - l'organisation garde toujours au moins un administrateur actif ;
 * - les accès à des outils qui ne sont plus souscrits sont conservés (ils redeviendront utiles au réabonnement).
 */
class ModifierUtilisateur
{
    public const ROLES_ATTRIBUABLES = [
        Utilisateur::ROLE_ADMIN_ORGANISATION,
        Utilisateur::ROLE_FACTURATION,
        Utilisateur::ROLE_UTILISATEUR,
    ];

    /**
     * @param  array<string, string>  $acces  code de l'outil => rôle (outils souscrits uniquement)
     */
    public function executer(Utilisateur $acteur, Utilisateur $cible, string $rolePortail, array $acces): void
    {
        $outilsSouscrits = OutilsSouscrits::pour($cible->organisation);

        $this->verifierRolePortail($acteur, $cible, $rolePortail);
        $nouveauxAcces = ValidationAcces::convertir($acces, $outilsSouscrits);

        $avant = $this->instantane($cible);

        DB::transaction(function () use ($cible, $rolePortail, $nouveauxAcces, $outilsSouscrits) {
            $cible->update(['role_portail' => $rolePortail]);

            // Accès conservés : ceux des outils qui ne sont plus souscrits
            $conserves = $cible->outils()
                ->whereNotIn('outils.id', $outilsSouscrits->pluck('id'))
                ->get()
                ->mapWithKeys(fn (Outil $o) => [$o->id => ['role' => $o->pivot->role]])
                ->all();

            $cible->outils()->sync($conserves + $nouveauxAcces);
        });

        $apres = $this->instantane($cible->fresh());

        if ($avant !== $apres) {
            JournalAudit::consigner('utilisateur_modifie', $acteur, $cible, $avant, $apres);
            SynchroniserUtilisateurKeycloak::dispatch($cible->id);
            app(Webhooks::class)->accesModifies($cible, $avant['acces'], $apres['acces']);
        }
    }

    private function verifierRolePortail(Utilisateur $acteur, Utilisateur $cible, string $rolePortail): void
    {
        if (! in_array($rolePortail, self::ROLES_ATTRIBUABLES, true)) {
            throw ValidationException::withMessages(['role_portail' => __('Ce rôle ne peut pas être attribué.')]);
        }

        $retireAdmin = $cible->role_portail === Utilisateur::ROLE_ADMIN_ORGANISATION
            && $rolePortail !== Utilisateur::ROLE_ADMIN_ORGANISATION;

        if ($retireAdmin && $acteur->is($cible)) {
            throw ValidationException::withMessages([
                'role_portail' => __("Vous ne pouvez pas retirer votre propre rôle d'administrateur. Demandez à un autre administrateur."),
            ]);
        }

        if ($retireAdmin && $this->autresAdministrateursActifs($cible) === 0) {
            throw ValidationException::withMessages([
                'role_portail' => __("L'organisation doit garder au moins un administrateur actif."),
            ]);
        }
    }

    private function autresAdministrateursActifs(Utilisateur $cible): int
    {
        return Utilisateur::where('organisation_id', $cible->organisation_id)
            ->where('id', '!=', $cible->id)
            ->where('role_portail', Utilisateur::ROLE_ADMIN_ORGANISATION)
            ->where('statut', 'actif')
            ->count();
    }

    /** État comparable pour le journal d'audit. */
    private function instantane(Utilisateur $u): array
    {
        $u->loadMissing('outils');

        return [
            'role_portail' => $u->role_portail,
            'acces' => $u->outils->sortBy('code')->mapWithKeys(fn (Outil $o) => [$o->code => $o->pivot->role])->all(),
        ];
    }
}
