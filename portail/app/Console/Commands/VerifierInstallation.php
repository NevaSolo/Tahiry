<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Contrôle d'une installation du portail (mise en service, après chaque déploiement) : configuration de production,
 * base, Redis, planificateur, file d'attente, Keycloak et envoi d'e-mails. Code de sortie 1 s'il y a une erreur.
 *
 *   php artisan tahiry:verifier-installation
 *   php artisan tahiry:verifier-installation --email=moi@exemple.mg   (envoie un e-mail de test par la file d'attente)
 */
class VerifierInstallation extends Command
{
    /** Clés écrites par le planificateur (chaque minute) et par la file d'attente (toutes les 5 minutes), voir routes/console.php. */
    public const BATTEMENT_PLANIFICATEUR = 'planificateur:battement';

    public const BATTEMENT_FILE = 'file:battement';

    protected $signature = 'tahiry:verifier-installation {--email= : adresse qui reçoit un e-mail de test}';

    protected $description = 'Vérifie que le portail est prêt pour la production (configuration, planificateur, file d’attente, e-mails…)';

    private array $lignes = [];

    public function handle(): int
    {
        $production = app()->environment('production');
        $attention = $production ? null : 'attention';

        // Configuration
        $this->verifier('Environnement', $production, 'production', 'APP_ENV='.app()->environment().' : mettre APP_ENV=production', $attention);
        $this->verifier('Mode débogage coupé', ! config('app.debug'), 'APP_DEBUG=false', 'APP_DEBUG=true : les erreurs détaillées seraient montrées aux utilisateurs', $attention);
        $this->verifier('Clé de chiffrement', filled(config('app.key')), 'présente', 'APP_KEY vide : php artisan key:generate');
        $this->verifier('Adresse publique en HTTPS', str_starts_with((string) config('app.url'), 'https://'), config('app.url'), 'APP_URL='.config('app.url').' : une adresse https:// est attendue', $attention);
        $this->verifier('Fuseau horaire', config('app.timezone') === 'Indian/Antananarivo', config('app.timezone'), 'APP_TIMEZONE='.config('app.timezone').' : les tâches planifiées partiraient à la mauvaise heure');
        $this->verifier('Langues proposées', true, implode(', ', array_keys(config('tahiry.langues'))));
        $this->verifier('Secret Keycloak du portail', filled(config('services.keycloak.client_secret')), 'présent', 'KEYCLOAK_CLIENT_SECRET vide : la connexion échouera');
        $this->verifier('Compte technique Keycloak', filled(config('services.keycloak.admin_client_secret')), 'présent', 'KEYCLOAK_ADMIN_CLIENT_SECRET vide : invitations et synchronisation impossibles');
        $this->verifier('Assets compilés', file_exists(public_path('build/manifest.json')), 'public/build', 'public/build/manifest.json absent : npm ci && npm run build');

        // Base, Redis, stockage
        try {
            DB::select('select 1');
            $this->verifier('Base de données', true, DB::connection()->getDatabaseName());
            Artisan::call('migrate:status', ['--pending' => true]);
            $enAttente = substr_count(Artisan::output(), 'Pending');
            $this->verifier('Migrations', $enAttente === 0, 'à jour', "{$enAttente} migration(s) en attente : php artisan migrate --force");
        } catch (Throwable $e) {
            $this->verifier('Base de données', false, '', 'connexion impossible : '.$e->getMessage());
        }
        if (in_array('redis', [config('cache.default'), config('queue.default'), config('session.driver')], true)) {
            try {
                Redis::connection()->ping();
                $this->verifier('Redis', true, config('database.redis.default.host').':'.config('database.redis.default.port'));
            } catch (Throwable $e) {
                $this->verifier('Redis', false, '', 'injoignable : '.$e->getMessage());
            }
        }
        $this->verifier('Stockage accessible en écriture', is_writable(storage_path('app')) && is_writable(storage_path('logs')), 'storage/app, storage/logs',
            'storage/ non accessible en écriture par le serveur web (chown www-data)');

        // Planificateur (battement chaque minute) et file d'attente (battement toutes les 5 minutes)
        $this->battement('Planificateur (cron)', self::BATTEMENT_PLANIFICATEUR, 180, 'ajouter la ligne cron « schedule:run » (docs/MISE_EN_SERVICE.md)');
        if (config('queue.default') !== 'sync') {
            $this->battement('File d’attente (Supervisor)', self::BATTEMENT_FILE, 660, 'lancer « queue:work » sous Supervisor (docs/MISE_EN_SERVICE.md) : sans elle, aucun e-mail ne part');
        }

        // Keycloak joignable
        $url = rtrim((string) config('services.keycloak.base_url'), '/').'/realms/'.config('services.keycloak.realms').'/.well-known/openid-configuration';
        try {
            $statut = Http::timeout(10)->get($url)->status();
            $this->verifier('Keycloak', $statut < 400, $url, "{$url} répond {$statut}");
        } catch (Throwable $e) {
            $this->verifier('Keycloak', false, '', "{$url} injoignable : ".$e->getMessage());
        }

        // E-mails
        $hote = (string) config('mail.mailers.smtp.host');
        $local = in_array($hote, ['127.0.0.1', 'localhost', 'mailpit'], true) || config('mail.default') !== 'smtp';
        $this->verifier('Serveur d’envoi d’e-mails', ! $local, $hote.':'.config('mail.mailers.smtp.port'),
            'MAIL_HOST='.$hote.' (mailer '.config('mail.default').') : e-mails de développement, rien ne part vraiment', $attention);
        $this->verifier('Adresse d’expédition', filled(config('mail.from.address')) && ! str_ends_with((string) config('mail.from.address'), '.local'),
            (string) config('mail.from.address'), 'MAIL_FROM_ADDRESS='.config('mail.from.address').' : adresse réelle attendue (avec Gmail : le compte lui-même)', $attention);
        if ($email = $this->option('email')) {
            try {
                // Envoi direct (sans la file) : l'erreur SMTP éventuelle s'affiche ici
                Mail::raw("E-mail de test du portail Tahiry (".config('app.url').").\nSi vous le recevez, l'envoi des e-mails fonctionne.", function ($m) use ($email) {
                    $m->to($email)->subject('Tahiry : e-mail de test');
                });
                $this->verifier('E-mail de test', true, "envoyé à {$email} (vérifiez la boîte de réception et les indésirables)");
            } catch (Throwable $e) {
                $this->verifier('E-mail de test', false, '', 'échec : '.$e->getMessage());
            }
        }

        $this->table(['', 'Contrôle', 'Résultat'], $this->lignes);
        $erreurs = count(array_filter($this->lignes, fn ($l) => $l[0] === 'ERREUR'));
        $attentions = count(array_filter($this->lignes, fn ($l) => $l[0] === 'attention'));
        $erreurs ? $this->error("{$erreurs} erreur(s), {$attentions} point(s) d’attention.") : $this->info("Aucune erreur, {$attentions} point(s) d’attention.");

        return $erreurs ? self::FAILURE : self::SUCCESS;
    }

    private function battement(string $controle, string $cle, int $ageMax, string $remede): void
    {
        $battement = Cache::get($cle);
        $age = $battement ? time() - (int) $battement : null;
        $this->verifier($controle, $age !== null && $age < $ageMax, $age !== null ? "dernier passage il y a {$age} s" : '',
            $age === null ? "jamais passé : {$remede}" : "dernier passage il y a {$age} s : ne tourne plus ({$remede})");
    }

    private function verifier(string $controle, bool $ok, string $detailOk, string $detailKo = '', ?string $niveauKo = null): void
    {
        $this->lignes[] = [$ok ? 'OK' : ($niveauKo ?? 'ERREUR'), $controle, $ok ? $detailOk : $detailKo];
    }
}
