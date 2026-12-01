<?php

namespace App\Actions;

use App\Actions\Utilisateurs\GererInvitations;
use App\Exceptions\ConnexionRefusee;
use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\JournalAudit;
use App\Models\Utilisateur;

/**
 * Retrouve l'utilisateur local correspondant à une identité Keycloak et vérifie qu'il peut entrer.
 *
 * Règles :
 * - recherche par identifiant Keycloak (sub), sinon par e-mail pour une première connexion ;
 * - un compte déjà rattaché à un autre identifiant Keycloak est refusé (pas de prise de contrôle par e-mail) ;
 * - l'utilisateur et son organisation doivent être actifs ;
 * - l'organisation du jeton (groupe Keycloak) doit être celle de l'utilisateur dans le portail.
 */
class RattacherUtilisateurKeycloak
{
    public function __construct(private readonly GererInvitations $invitations) {}

    /**
     * @param  array<int, string>  $organisationsJeton  codes des groupes /organisations/<code>
     */
    public function executer(string $identifiantKeycloak, ?string $email, array $organisationsJeton): Utilisateur
    {
        $utilisateur = Utilisateur::with('organisation')->where('identifiant_keycloak', $identifiantKeycloak)->first();

        if (! $utilisateur && $email) {
            $utilisateur = Utilisateur::with('organisation')->where('email', mb_strtolower($email))->first();

            if ($utilisateur && $utilisateur->identifiant_keycloak && $utilisateur->identifiant_keycloak !== $identifiantKeycloak) {
                $this->refuser('identite_differente', $utilisateur,
                    'Ce compte est déjà associé à une autre identité. Contactez votre administrateur.');
            }
        }

        if (! $utilisateur) {
            $this->refuser('compte_inconnu', null,
                "Votre compte n'est rattaché à aucune organisation sur Tahiry. Demandez une invitation à votre administrateur.");
        }

        // Première connexion d'un invité : l'invitation est acceptée (refus si elle a expiré ou été annulée)
        if ($utilisateur->statut === 'invite') {
            try {
                $this->invitations->accepter($utilisateur);
            } catch (ConnexionRefusee $refus) {
                $this->refuser($refus->motif, $utilisateur, $refus->getMessage());
            }
        }

        if (! $utilisateur->estActif()) {
            $this->refuser('compte_desactive', $utilisateur,
                'Votre compte est désactivé. Contactez l\'administrateur de votre organisation.');
        }

        if (! $utilisateur->organisation->estActive()) {
            $this->refuser('organisation_suspendue', $utilisateur,
                "L'accès de votre organisation est suspendu. Contactez le support Tahiry.");
        }

        if (! in_array($utilisateur->organisation->code, $organisationsJeton, true)) {
            $this->refuser('organisation_incoherente', $utilisateur,
                "Votre compte n'est pas correctement configuré (organisation). Contactez le support Tahiry.");
        }

        $premiereConnexion = $utilisateur->identifiant_keycloak === null;

        $utilisateur->forceFill([
            'identifiant_keycloak' => $identifiantKeycloak,
            'derniere_connexion_le' => now(),
        ])->save();

        JournalAudit::consigner('connexion', $utilisateur, apres: ['premiere_connexion' => $premiereConnexion]);

        // Corrige tout écart éventuel entre le portail et Keycloak (rôles, accès)
        SynchroniserUtilisateurKeycloak::dispatch($utilisateur->id);

        return $utilisateur;
    }

    private function refuser(string $motif, ?Utilisateur $utilisateur, string $message): never
    {
        JournalAudit::consigner('connexion_refusee', $utilisateur, apres: ['motif' => $motif]);

        throw new ConnexionRefusee($message, $motif);
    }
}
