<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client de l'API d'administration Keycloak, avec le compte technique « portail-admin »
 * (droits limités : manage-users, view-users, query-users, query-groups).
 */
class KeycloakAdmin
{
    private const CLE_CACHE_JETON = 'keycloak.admin.jeton';

    public function __construct(private readonly Keycloak $keycloak) {}

    /**
     * Crée un compte sans mot de passe, rattaché au groupe de l'organisation.
     *
     * @return string identifiant Keycloak (sub)
     *
     * @throws CompteKeycloakExistant si l'e-mail est déjà utilisé dans Keycloak
     */
    public function creerUtilisateur(string $email, string $prenom, string $nom, string $codeOrganisation): string
    {
        $reponse = $this->requete()->post($this->urlAdmin('/users'), [
            'username' => mb_strtolower($email),
            'email' => mb_strtolower($email),
            'firstName' => $prenom,
            'lastName' => $nom,
            'enabled' => true,
            'emailVerified' => true,
            'groups' => ["/organisations/{$codeOrganisation}"],
            'attributes' => ['locale' => ['fr']],
        ]);

        if ($reponse->status() === 409) {
            throw new CompteKeycloakExistant("Un compte Keycloak existe déjà pour {$email}.");
        }

        $reponse->throw();

        // L'identifiant est dans l'en-tête Location : …/users/{id}
        $identifiant = basename((string) $reponse->header('Location'));

        if ($identifiant === '' || $identifiant === 'users') {
            throw new RuntimeException('Keycloak n\'a pas renvoyé l\'identifiant du compte créé.');
        }

        return $identifiant;
    }

    /**
     * Envoie l'e-mail Keycloak qui permet de choisir son mot de passe (lien signé, durée limitée).
     *
     * @param  array<int, string>  $actions  ex. ['UPDATE_PASSWORD']
     */
    public function envoyerEmailActions(string $identifiant, array $actions, int $dureeSecondes, string $redirection): void
    {
        $this->requete()
            ->withQueryParameters([
                'client_id' => config('services.keycloak.client_id'),
                'redirect_uri' => $redirection,
                'lifespan' => $dureeSecondes,
            ])
            ->put($this->urlAdmin("/users/{$identifiant}/execute-actions-email"), $actions)
            ->throw();
    }

    /** Identifiant du compte ayant exactement cet e-mail, ou null. */
    public function trouverParEmail(string $email): ?string
    {
        $comptes = $this->requete()
            ->get($this->urlAdmin('/users'), ['email' => mb_strtolower($email), 'exact' => 'true', 'briefRepresentation' => 'true'])
            ->throw()
            ->json() ?? [];

        $correspondants = array_values(array_filter($comptes, fn (array $c) => mb_strtolower($c['email'] ?? '') === mb_strtolower($email)));

        return count($correspondants) === 1 ? $correspondants[0]['id'] : null;
    }

    /** Représentation complète d'un compte, ou null s'il n'existe plus dans Keycloak. */
    public function lireUtilisateur(string $identifiant): ?array
    {
        $reponse = $this->requete()->get($this->urlAdmin("/users/{$identifiant}"));

        if ($reponse->status() === 404) {
            return null;
        }

        return $reponse->throw()->json();
    }

    /** Met à jour un compte à partir de sa représentation complète (lue avec lireUtilisateur). */
    public function mettreAJourUtilisateur(string $identifiant, array $representation): void
    {
        $this->requete()->put($this->urlAdmin("/users/{$identifiant}"), $representation)->throw();
    }

    /**
     * Identifiants enregistrés d'un compte (mot de passe, application d'authentification « otp »…).
     *
     * @return array<int, array{id: string, type: string, userLabel?: string, createdDate?: int}>
     */
    public function identifiants(string $identifiant): array
    {
        return $this->requete()->get($this->urlAdmin("/users/{$identifiant}/credentials"))->throw()->json() ?? [];
    }

    public function supprimerIdentifiant(string $identifiant, string $identifiantCredential): void
    {
        $reponse = $this->requete()->delete($this->urlAdmin("/users/{$identifiant}/credentials/{$identifiantCredential}"));

        if ($reponse->status() !== 404) {
            $reponse->throw();
        }
    }

    /** Ferme toutes les sessions Keycloak du compte (donc portail et outils). */
    public function fermerSessions(string $identifiant): void
    {
        $this->requete()->post($this->urlAdmin("/users/{$identifiant}/logout"))->throw();
    }

    /**
     * Groupes dont le compte est membre.
     *
     * @return array<string, string> chemin => identifiant du groupe
     */
    public function groupesUtilisateur(string $identifiant): array
    {
        $groupes = $this->requete()->get($this->urlAdmin("/users/{$identifiant}/groups"), ['max' => 500])->throw()->json() ?? [];

        return collect($groupes)->mapWithKeys(fn (array $g) => [$g['path'] => $g['id']])->all();
    }

    /** Identifiant d'un groupe à partir de son chemin (ex. /outils/recouvrement/agent), ou null s'il n'existe pas. */
    public function identifiantGroupe(string $chemin): ?string
    {
        $cle = 'keycloak.groupe.'.md5($chemin);

        if (Cache::has($cle)) {
            return Cache::get($cle) ?: null;
        }

        $reponse = $this->requete()->get($this->urlAdmin('/group-by-path'.$chemin));
        $identifiant = $reponse->status() === 404 ? '' : (string) $reponse->throw()->json('id');

        // Les groupes changent rarement : une heure de cache (y compris « inexistant », pour 5 minutes)
        Cache::put($cle, $identifiant, $identifiant === '' ? 300 : 3600);

        return $identifiant ?: null;
    }

    public function ajouterAuGroupe(string $identifiant, string $identifiantGroupe): void
    {
        $this->requete()->put($this->urlAdmin("/users/{$identifiant}/groups/{$identifiantGroupe}"))->throw();
    }

    public function retirerDuGroupe(string $identifiant, string $identifiantGroupe): void
    {
        $this->requete()->delete($this->urlAdmin("/users/{$identifiant}/groups/{$identifiantGroupe}"))->throw();
    }

    public function supprimerUtilisateur(string $identifiant): void
    {
        $reponse = $this->requete()->delete($this->urlAdmin("/users/{$identifiant}"));

        if ($reponse->status() !== 404) {
            $reponse->throw();
        }
    }

    /** Jeton du compte technique, mis en cache jusqu'à peu avant son expiration. */
    private function jeton(): string
    {
        $enCache = Cache::get(self::CLE_CACHE_JETON);
        if ($enCache) {
            return $enCache;
        }

        $reponse = Http::asForm()->timeout(10)->post($this->keycloak->urlRealm().'/protocol/openid-connect/token', [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.keycloak.admin_client_id'),
            'client_secret' => config('services.keycloak.admin_client_secret'),
        ]);

        if (! $reponse->successful()) {
            throw new RuntimeException('Authentification du compte technique Keycloak impossible (HTTP '.$reponse->status().').');
        }

        $jeton = $reponse->json('access_token');
        Cache::put(self::CLE_CACHE_JETON, $jeton, max(30, (int) $reponse->json('expires_in', 300) - 30));

        return $jeton;
    }

    private function requete(): PendingRequest
    {
        return Http::withToken($this->jeton())->acceptJson()->timeout(10);
    }

    private function urlAdmin(string $chemin): string
    {
        return rtrim(config('services.keycloak.base_url'), '/').'/admin/realms/'.config('services.keycloak.realms').$chemin;
    }
}
