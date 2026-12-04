<?php

namespace App\Actions\Utilisateurs;

use App\Exceptions\ConnexionRefusee;
use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\Invitation;
use App\Models\Organisation;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Notifications\InvitationEnvoyee;
use App\Services\CompteKeycloakExistant;
use App\Services\KeycloakAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Invitations (F-21) : envoi, renvoi, annulation, acceptation.
 *
 * Inviter crée le compte local (statut « invite ») ET le compte Keycloak (sans mot de passe),
 * puis Keycloak envoie l'e-mail « choisir mon mot de passe » (lien valable 72 h).
 * Le portail ne voit jamais le mot de passe. À la première connexion, le compte devient « actif ».
 * Si un mobile est renseigné, un SMS prévient aussi l'invité d'ouvrir cet e-mail (InvitationEnvoyee).
 */
class GererInvitations
{
    private const ACTION_MOT_DE_PASSE = ['UPDATE_PASSWORD'];

    public function __construct(private readonly KeycloakAdmin $keycloak) {}

    /**
     * @param  array{prenom: string, nom: string, email: string, telephone?: ?string, agence_id?: ?int, role_portail: string, acces: array<string, string>}  $donnees
     */
    public function inviter(?Utilisateur $acteur, array $donnees, ?Organisation $organisation = null): Utilisateur
    {
        // Par défaut l'organisation de la personne qui invite ; le back-office éditeur peut viser une organisation cliente.
        // Sans acteur (commande tahiry:creer-super-admin, première installation), l'organisation est obligatoire.
        $organisation ??= $acteur?->organisation ?? throw new \InvalidArgumentException('Organisation requise sans acteur.');
        $email = mb_strtolower(trim($donnees['email']));

        if (Utilisateur::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('Cette adresse e-mail est déjà utilisée par un compte Tahiry.')]);
        }

        $this->verifierLimite($organisation);
        $acces = ValidationAcces::convertir($donnees['acces'] ?? [], OutilsSouscrits::pour($organisation));

        try {
            $identifiantKeycloak = $this->keycloak->creerUtilisateur($email, $donnees['prenom'], $donnees['nom'], $organisation->code);
        } catch (CompteKeycloakExistant) {
            throw ValidationException::withMessages(['email' => __('Un compte de connexion existe déjà pour cette adresse e-mail. Contactez le support Tahiry.')]);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['email' => __('Le service de connexion ne répond pas. Réessayez dans quelques instants.')]);
        }

        try {
            $invite = DB::transaction(function () use ($acteur, $organisation, $donnees, $email, $acces, $identifiantKeycloak) {
                $invite = Utilisateur::create([
                    'identifiant_keycloak' => $identifiantKeycloak,
                    'organisation_id' => $organisation->id,
                    'agence_id' => $donnees['agence_id'] ?? null,
                    'prenom' => $donnees['prenom'],
                    'nom' => $donnees['nom'],
                    'email' => $email,
                    'telephone' => $donnees['telephone'] ?? null,
                    'role_portail' => $donnees['role_portail'],
                    'statut' => 'invite',
                ]);
                $invite->outils()->sync($acces);

                Invitation::create([
                    'organisation_id' => $organisation->id,
                    'utilisateur_id' => $invite->id,
                    'invite_par' => $acteur?->id,
                    'email' => $email,
                    'envoyee_le' => now(),
                    'expire_le' => now()->addSeconds(config('services.keycloak.duree_invitation')),
                ]);

                // Dans la transaction : si l'e-mail ne part pas, rien n'est enregistré
                $this->envoyerEmail($identifiantKeycloak);

                return $invite;
            });
        } catch (Throwable $e) {
            // Retour arrière côté Keycloak : pas de compte orphelin
            rescue(fn () => $this->keycloak->supprimerUtilisateur($identifiantKeycloak), report: true);
            report($e);
            throw ValidationException::withMessages(['email' => __("L'e-mail d'invitation n'a pas pu être envoyé. Aucun compte n'a été créé, réessayez.")]);
        }

        JournalAudit::consigner('invitation_envoyee', $acteur, $invite, apres: [
            'email' => $email, 'role_portail' => $donnees['role_portail'], 'acces' => $donnees['acces'] ?? [],
        ]);

        // Rôle portail et accès aux outils recopiés dans Keycloak (groupes)
        SynchroniserUtilisateurKeycloak::dispatch($invite->id);

        // SMS « ouvrez votre e-mail » si un mobile est renseigné (le lien lui-même reste dans l'e-mail Keycloak)
        $invite->notify(new InvitationEnvoyee);

        return $invite;
    }

    public function renvoyer(Utilisateur $acteur, Utilisateur $invite): void
    {
        $invitation = $this->invitationEnAttente($invite);

        try {
            $this->envoyerEmail($invite->identifiant_keycloak);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['invitation' => __("L'e-mail n'a pas pu être renvoyé. Réessayez dans quelques instants.")]);
        }

        $invitation->update([
            'nombre_envois' => $invitation->nombre_envois + 1,
            'envoyee_le' => now(),
            'expire_le' => now()->addSeconds(config('services.keycloak.duree_invitation')),
        ]);

        JournalAudit::consigner('invitation_renvoyee', $acteur, $invite, apres: ['envoi' => $invitation->nombre_envois]);

        $invite->notify(new InvitationEnvoyee);
    }

    /** Annule l'invitation : supprime le compte Keycloak et le compte local « invité ». */
    public function annuler(Utilisateur $acteur, Utilisateur $invite): void
    {
        $invitation = $this->invitationEnAttente($invite);

        try {
            $this->keycloak->supprimerUtilisateur($invite->identifiant_keycloak);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['invitation' => __("L'invitation n'a pas pu être annulée. Réessayez dans quelques instants.")]);
        }

        JournalAudit::consigner('invitation_annulee', $acteur, $invite, avant: ['email' => $invite->email]);

        DB::transaction(function () use ($invitation, $invite) {
            $invitation->update(['annulee_le' => now()]);
            $invite->delete();
        });
    }

    /**
     * Première connexion d'un invité (appelé par RattacherUtilisateurKeycloak).
     *
     * @throws ConnexionRefusee si l'invitation est annulée ou expirée
     */
    public function accepter(Utilisateur $invite): void
    {
        $invitation = Invitation::where('utilisateur_id', $invite->id)->enAttente()->latest('id')->first();

        if (! $invitation || $invitation->estExpiree()) {
            throw new ConnexionRefusee(
                "Votre invitation a expiré. Demandez à l'administrateur de votre organisation de vous la renvoyer.",
                'invitation_expiree',
            );
        }

        DB::transaction(function () use ($invitation, $invite) {
            $invitation->update(['acceptee_le' => now()]);
            $invite->update(['statut' => 'actif']);
        });

        JournalAudit::consigner('invitation_acceptee', $invite, $invite);

        // Cloche de la personne qui a invité
        $invitant = $invitation->invite_par ? Utilisateur::find($invitation->invite_par) : null;
        if ($invitant?->estActif()) {
            $invitant->notify(new \App\Notifications\InvitationAcceptee($invite));
        }
    }

    private function envoyerEmail(string $identifiantKeycloak): void
    {
        $this->keycloak->envoyerEmailActions(
            $identifiantKeycloak,
            self::ACTION_MOT_DE_PASSE,
            config('services.keycloak.duree_invitation'),
            route('accueil'),
        );
    }

    private function invitationEnAttente(Utilisateur $invite): Invitation
    {
        $invitation = $invite->statut === 'invite'
            ? Invitation::where('utilisateur_id', $invite->id)->enAttente()->latest('id')->first()
            : null;

        if (! $invitation) {
            throw ValidationException::withMessages(['invitation' => __("Ce compte n'a pas d'invitation en attente.")]);
        }

        return $invitation;
    }

    /** Comptes actifs + invitations en attente ne dépassent pas la limite de l'abonnement. */
    private function verifierLimite(Organisation $organisation): void
    {
        $limite = $organisation->abonnementEnVigueur?->limiteUtilisateurs();

        if ($limite === null) {
            return;
        }

        $occupes = Utilisateur::where('organisation_id', $organisation->id)->whereIn('statut', ['actif', 'invite'])->count();

        if ($occupes >= $limite) {
            throw ValidationException::withMessages([
                'email' => __('Votre abonnement est limité à :limite utilisateurs (invitations en attente comprises). Désactivez un compte ou augmentez votre offre.', ['limite' => $limite]),
            ]);
        }
    }
}
