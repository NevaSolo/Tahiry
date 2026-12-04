<?php

namespace App\Services;

use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\Log;

/**
 * Recopie dans Keycloak l'état d'un utilisateur tel qu'il est dans le portail (seule source de vérité).
 *
 * Les rôles sont portés par des GROUPES Keycloak (configurés dans auth/realms/tahiry-realm.json) :
 *   /organisations/<code>             organisation (revendication « organisations » du jeton)
 *   /roles-portail/<rôle>             rôle de realm du même nom
 *   /outils/<code outil>/<rôle>       rôle du client Keycloak de l'outil
 * La synchronisation ne fait qu'ajouter ou retirer le compte dans ces groupes : le compte technique
 * du portail n'a besoin d'aucun droit sur la configuration des applications.
 *
 * Elle est idempotente : on peut la relancer autant de fois que nécessaire.
 */
class SynchronisationKeycloak
{
    /** Seuls les groupes sous ces préfixes sont gérés par le portail (les autres ne sont jamais touchés). */
    private const PREFIXES_GERES = ['/organisations/', '/roles-portail/', '/outils/'];

    public function __construct(private readonly KeycloakAdmin $keycloak) {}

    /**
     * @return array{ajoutes: string[], retires: string[], ignores: string[], actif: bool, sessions_fermees: bool}|null
     *         null si l'utilisateur n'a pas (encore) de compte Keycloak
     */
    public function synchroniser(Utilisateur $utilisateur): ?array
    {
        if (! $utilisateur->identifiant_keycloak && ! $this->rattacherParEmail($utilisateur)) {
            return null;
        }

        $compte = $this->keycloak->lireUtilisateur($utilisateur->identifiant_keycloak);

        if ($compte === null) {
            Log::warning('Synchronisation Keycloak : compte introuvable', ['utilisateur' => $utilisateur->id]);

            return null;
        }

        $utilisateur->loadMissing('organisation', 'outils');
        $rapport = ['ajoutes' => [], 'retires' => [], 'ignores' => [], 'actif' => true, 'sessions_fermees' => false];

        // 1. Groupes
        $voulus = $this->groupesVoulus($utilisateur);
        $actuels = array_filter(
            $this->keycloak->groupesUtilisateur($utilisateur->identifiant_keycloak),
            fn (string $chemin) => $this->estGere($chemin),
            ARRAY_FILTER_USE_KEY,
        );

        foreach ($voulus as $chemin) {
            if (isset($actuels[$chemin])) {
                continue;
            }

            $idGroupe = $this->keycloak->identifiantGroupe($chemin);

            if ($idGroupe === null) {
                // Ex. outil dont le client Keycloak n'est pas encore configuré : signalé, sans bloquer le reste
                $rapport['ignores'][] = $chemin;

                continue;
            }

            $this->keycloak->ajouterAuGroupe($utilisateur->identifiant_keycloak, $idGroupe);
            $rapport['ajoutes'][] = $chemin;
        }

        foreach ($actuels as $chemin => $idGroupe) {
            if (! in_array($chemin, $voulus, true)) {
                $this->keycloak->retirerDuGroupe($utilisateur->identifiant_keycloak, $idGroupe);
                $rapport['retires'][] = $chemin;
            }
        }

        // 2. Compte : activé ou non, nom affiché
        $actif = $utilisateur->statut !== 'desactive';
        $rapport['actif'] = $actif;

        // Langue (F-80) : attribut « locale » de Keycloak, pour sa page de connexion et ses e-mails (mot de passe oublié…)
        $langueKeycloak = $compte['attributes']['locale'][0] ?? null;

        if ($compte['enabled'] !== $actif || ($compte['firstName'] ?? null) !== $utilisateur->prenom || ($compte['lastName'] ?? null) !== $utilisateur->nom
            || $langueKeycloak !== $utilisateur->langueEffective()) {
            $this->keycloak->mettreAJourUtilisateur($utilisateur->identifiant_keycloak, array_merge($compte, [
                'enabled' => $actif,
                'firstName' => $utilisateur->prenom,
                'lastName' => $utilisateur->nom,
                'attributes' => array_merge($compte['attributes'] ?? [], ['locale' => [$utilisateur->langueEffective()]]),
            ]));
        }

        // 3. Compte désactivé : fermeture de toutes ses sessions (portail et outils)
        if (! $actif) {
            $this->keycloak->fermerSessions($utilisateur->identifiant_keycloak);
            $rapport['sessions_fermees'] = true;
        }

        if ($rapport['ignores'] !== []) {
            Log::notice('Synchronisation Keycloak : groupes absents de Keycloak', ['utilisateur' => $utilisateur->id, 'groupes' => $rapport['ignores']]);
        }

        return $rapport;
    }

    /** @return string[] chemins des groupes dont l'utilisateur doit être membre */
    public function groupesVoulus(Utilisateur $utilisateur): array
    {
        return array_values(array_unique([
            '/organisations/'.$utilisateur->organisation->code,
            '/roles-portail/'.$utilisateur->role_portail,
            ...$utilisateur->outils->map(fn (Outil $o) => "/outils/{$o->code}/{$o->pivot->role}")->all(),
        ]));
    }

    /**
     * Compte local sans identifiant Keycloak (jamais connecté depuis sa création dans le portail) :
     * on cherche un compte Keycloak ayant exactement le même e-mail — même règle qu'à la connexion.
     */
    private function rattacherParEmail(Utilisateur $utilisateur): bool
    {
        $identifiant = $this->keycloak->trouverParEmail($utilisateur->email);

        if (! $identifiant || Utilisateur::where('identifiant_keycloak', $identifiant)->exists()) {
            return false;
        }

        $utilisateur->forceFill(['identifiant_keycloak' => $identifiant])->save();

        return true;
    }

    private function estGere(string $chemin): bool
    {
        foreach (self::PREFIXES_GERES as $prefixe) {
            if (str_starts_with($chemin, $prefixe)) {
                return true;
            }
        }

        return false;
    }
}
