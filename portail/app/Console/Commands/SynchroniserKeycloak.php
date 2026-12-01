<?php

namespace App\Console\Commands;

use App\Models\Utilisateur;
use App\Services\SynchronisationKeycloak;
use Illuminate\Console\Command;
use Throwable;

/**
 * Resynchronise immédiatement un ou tous les utilisateurs vers Keycloak.
 * Utile après une restauration, un import du realm ou une panne prolongée de Keycloak.
 *
 *   php artisan tahiry:synchroniser-keycloak hery@exemple.mg
 *   php artisan tahiry:synchroniser-keycloak --tous
 */
class SynchroniserKeycloak extends Command
{
    protected $signature = 'tahiry:synchroniser-keycloak {email? : e-mail de l\'utilisateur} {--tous : tous les utilisateurs ayant un compte Keycloak}';

    protected $description = 'Recopie dans Keycloak les rôles, accès et statut des utilisateurs du portail';

    public function handle(SynchronisationKeycloak $synchronisation): int
    {
        if (! $this->argument('email') && ! $this->option('tous')) {
            $this->error('Indiquez un e-mail ou --tous.');

            return self::INVALID;
        }

        $utilisateurs = Utilisateur::query()
            ->when($this->argument('email'), fn ($q, $email) => $q->where('email', mb_strtolower($email)))
            ->orderBy('id')
            ->get();

        $echecs = 0;

        foreach ($utilisateurs as $u) {
            try {
                $rapport = $synchronisation->synchroniser($u);
            } catch (Throwable $e) {
                $echecs++;
                $this->error("{$u->email} : échec ({$e->getMessage()})");

                continue;
            }

            if ($rapport === null) {
                $this->line("{$u->email} : pas de compte Keycloak (jamais connecté ni invité), ignoré");

                continue;
            }

            $this->info(sprintf(
                '%s : %s%s%s%s',
                $u->email,
                $rapport['actif'] ? 'actif' : 'désactivé, sessions fermées',
                $rapport['ajoutes'] ? ' · ajouté à '.implode(', ', $rapport['ajoutes']) : '',
                $rapport['retires'] ? ' · retiré de '.implode(', ', $rapport['retires']) : '',
                $rapport['ignores'] ? ' · groupes absents de Keycloak : '.implode(', ', $rapport['ignores']) : '',
            ));
        }

        return $echecs === 0 ? self::SUCCESS : self::FAILURE;
    }
}
