<?php

namespace App\Console\Commands;

use App\Actions\Utilisateurs\GererInvitations;
use App\Models\Organisation;
use App\Models\Utilisateur;
use App\Services\KeycloakAdmin;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Première installation : crée l'organisation éditeur « tahiry » (portail + groupe Keycloak) et invite
 * un super-admin. Keycloak lui envoie l'e-mail « choisir mon mot de passe » ; la double authentification
 * lui sera demandée à la première connexion. Sans danger si relancée : rien n'est créé en double.
 *
 *   php artisan tahiry:creer-super-admin prenom.nom@exemple.mg --prenom=Prénom --nom=Nom
 */
class CreerSuperAdmin extends Command
{
    protected $signature = 'tahiry:creer-super-admin {email : e-mail du super-admin} {--prenom= : prénom} {--nom= : nom}';

    protected $description = "Crée l'organisation éditeur et invite un super-admin (première installation)";

    public function handle(GererInvitations $invitations, KeycloakAdmin $keycloak): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $prenom = trim((string) ($this->option('prenom') ?? ''));
        $nom = trim((string) ($this->option('nom') ?? ''));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $prenom === '' || $nom === '') {
            $this->error('Indiquez un e-mail valide, --prenom et --nom.');

            return self::INVALID;
        }

        $existant = Utilisateur::where('email', $email)->first();
        if ($existant) {
            $this->warn("Un compte existe déjà pour {$email} (rôle {$existant->role_portail}, statut {$existant->statut}). Rien n'a été modifié.");

            return self::SUCCESS;
        }

        $tahiry = Organisation::firstOrCreate(['code' => 'tahiry'], [
            'nom' => 'Tahiry (éditeur)', 'type' => 'editeur', 'statut' => 'actif',
        ]);

        $keycloak->creerGroupeOrganisation('tahiry');

        try {
            $invitations->inviter(null, [
                'prenom' => $prenom,
                'nom' => $nom,
                'email' => $email,
                'role_portail' => Utilisateur::ROLE_SUPER_ADMIN,
                'acces' => [],
            ], $tahiry);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info("Invitation envoyée à {$email} : ouvrir l'e-mail « choisir mon mot de passe » (valable 72 h), puis se connecter au portail.");
        $this->line("Le rôle super-admin est recopié dans Keycloak par la file d'attente : vérifiez qu'elle tourne (Supervisor).");

        return self::SUCCESS;
    }
}
