<?php

namespace App\Services;

use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Double authentification (F-03). La règle est appliquée par Keycloak (parcours « navigateur-tahiry ») :
 * obligatoire pour les rôles qui incluent « double_authentification_obligatoire » (administrateurs),
 * facultative sinon. Le portail affiche l'état et permet de retirer un appareil ; il ne voit jamais la clé secrète.
 */
class DoubleAuthentification
{
    /** Rôles portail pour lesquels Keycloak impose la double authentification. */
    public const ROLES_OBLIGATOIRES = [Utilisateur::ROLE_ADMIN_ORGANISATION, Utilisateur::ROLE_SUPER_ADMIN];

    public function __construct(private readonly KeycloakAdmin $keycloak) {}

    public function estObligatoire(Utilisateur $utilisateur): bool
    {
        return in_array($utilisateur->role_portail, self::ROLES_OBLIGATOIRES, true);
    }

    /**
     * @return array{disponible: bool, active: bool, obligatoire: bool, appareils: array<int, array{nom: string, ajouteLe: ?string}>}
     */
    public function etat(Utilisateur $utilisateur): array
    {
        $etat = ['disponible' => false, 'active' => false, 'obligatoire' => $this->estObligatoire($utilisateur), 'appareils' => []];

        if (! $utilisateur->identifiant_keycloak) {
            return $etat; // jamais connecté : pas encore de compte Keycloak rattaché
        }

        $appareils = collect($this->keycloak->identifiants($utilisateur->identifiant_keycloak))
            ->where('type', 'otp')
            ->map(fn (array $c) => [
                'nom' => $c['userLabel'] ?? 'Application d’authentification',
                'ajouteLe' => isset($c['createdDate']) ? Carbon::createFromTimestampMs($c['createdDate'])->toIso8601String() : null,
            ])
            ->values()
            ->all();

        return ['disponible' => true, 'active' => $appareils !== [], 'obligatoire' => $etat['obligatoire'], 'appareils' => $appareils];
    }

    /**
     * Retire tous les appareils de double authentification du compte.
     * Si elle est obligatoire pour ce compte, Keycloak en imposera une nouvelle configuration à la prochaine connexion.
     *
     * @param  bool  $parUnAdministrateur  réinitialisation par un administrateur (téléphone perdu) plutôt que par la personne elle-même
     */
    public function retirer(Utilisateur $acteur, Utilisateur $cible, bool $parUnAdministrateur = false): int
    {
        if (! $cible->identifiant_keycloak) {
            throw ValidationException::withMessages(['double_authentification' => __('Ce compte ne s’est encore jamais connecté.')]);
        }

        // Pour soi-même avec une double authentification obligatoire, retirer n'a de sens que pour remplacer l'appareil
        $remplacement = ! $parUnAdministrateur && $acteur->is($cible) && $this->estObligatoire($cible);

        $appareils = collect($this->keycloak->identifiants($cible->identifiant_keycloak))->where('type', 'otp');

        foreach ($appareils as $appareil) {
            $this->keycloak->supprimerIdentifiant($cible->identifiant_keycloak, $appareil['id']);
        }

        JournalAudit::consigner(
            $parUnAdministrateur ? 'double_authentification_reinitialisee' : 'double_authentification_retiree',
            $acteur,
            $cible,
            apres: ['appareils' => $appareils->count(), 'remplacement' => $remplacement],
        );

        return $appareils->count();
    }
}
