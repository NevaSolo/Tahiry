<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Contrôle d'une installation (mise en service, après chaque déploiement) : configuration de production, base,
 * stockage, planificateur, portail, Keycloak et envoi d'e-mails. Code de sortie 1 s'il y a une erreur.
 *
 *   php artisan recouvrement:verifier-installation
 *   php artisan recouvrement:verifier-installation --email=moi@exemple.mg   (envoie un e-mail de test)
 */
class VerifierInstallation extends Command
{
    /** Clé écrite chaque minute par le planificateur (routes/console.php). */
    public const BATTEMENT = 'planificateur:battement';

    protected $signature = 'recouvrement:verifier-installation {--email= : adresse qui reçoit un e-mail de test}';

    protected $description = 'Vérifie que l’outil est prêt pour la production (configuration, planificateur, e-mails…)';

    private array $lignes = [];

    public function handle(): int
    {
        $production = app()->environment('production');

        // Configuration
        $this->verifier('Environnement', $production, 'production', 'APP_ENV='.app()->environment().' : mettre APP_ENV=production', $production ? null : 'attention');
        $this->verifier('Mode débogage coupé', ! config('app.debug'), 'APP_DEBUG=false', 'APP_DEBUG=true : les erreurs détaillées seraient montrées aux utilisateurs', $production ? null : 'attention');
        $this->verifier('Clé de chiffrement', filled(config('app.key')), 'présente', 'APP_KEY vide : php artisan key:generate');
        $https = str_starts_with((string) config('app.url'), 'https://');
        $this->verifier('Adresse publique en HTTPS', $https, config('app.url'), 'APP_URL='.config('app.url').' : une adresse https:// est attendue', $production ? null : 'attention');
        $this->verifier('Fuseau horaire', config('app.timezone') === 'Indian/Antananarivo', config('app.timezone'), 'APP_TIMEZONE='.config('app.timezone').' : les tâches du matin partiraient à la mauvaise heure');
        $this->verifier('Langues proposées', true, implode(', ', config('recouvrement.langues')));

        $this->verifier('Secret Keycloak de l’outil', filled(config('services.keycloak.client_secret')), 'présent', 'KEYCLOAK_CLIENT_SECRET vide : la connexion échouera');
        $this->verifier('Secret des webhooks du portail', filled(config('services.portail.secret_webhook')), 'présent', 'TAHIRY_WEBHOOK_SECRET vide : les coupures d’accès envoyées par le portail seront refusées');

        // Base de données et stockage
        try {
            DB::select('select 1');
            $this->verifier('Base de données', true, DB::connection()->getDatabaseName());
            Artisan::call('migrate:status', ['--pending' => true]);
            $enAttente = substr_count(Artisan::output(), 'Pending');
            $this->verifier('Migrations', $enAttente === 0, 'à jour', "{$enAttente} migration(s) en attente : php artisan migrate --force");
        } catch (Throwable $e) {
            $this->verifier('Base de données', false, '', 'connexion impossible : '.$e->getMessage());
        }
        $this->verifier('Stockage accessible en écriture', is_writable(storage_path('app')) && is_writable(storage_path('logs')), 'storage/app, storage/logs',
            'storage/ non accessible en écriture par le serveur web (chown www-data)');

        // Planificateur : battement de moins de 3 minutes
        $battement = Cache::get(self::BATTEMENT);
        $age = $battement ? time() - (int) $battement : null;
        $this->verifier('Planificateur (cron)', $age !== null && $age < 180, $age !== null ? "dernier passage il y a {$age} s" : '',
            $age === null ? 'jamais passé : ajouter la ligne cron « schedule:run » (docs/MISE_EN_SERVICE.md)' : "dernier passage il y a {$age} s : le cron ne tourne plus");

        // Portail et Keycloak joignables
        $this->joignable('Portail Tahiry', rtrim((string) config('services.portail.url'), '/').'/up');
        $this->joignable('Keycloak', rtrim((string) config('services.keycloak.base_url'), '/').'/realms/'.config('services.keycloak.realms').'/.well-known/openid-configuration');

        // E-mails
        $hote = (string) config('mail.mailers.smtp.host');
        $local = in_array($hote, ['127.0.0.1', 'localhost', 'mailpit'], true) || config('mail.default') !== 'smtp';
        $this->verifier('Serveur d’envoi d’e-mails', ! $local, $hote.':'.config('mail.mailers.smtp.port'),
            'MAIL_HOST='.$hote.' (mailer '.config('mail.default').') : e-mails de développement, rien ne part vraiment', $production ? null : 'attention');
        $this->verifier('Adresse d’expédition', filled(config('mail.from.address')) && ! str_ends_with((string) config('mail.from.address'), '.local'),
            (string) config('mail.from.address'), 'MAIL_FROM_ADDRESS='.config('mail.from.address').' : adresse réelle attendue (avec Gmail : le compte lui-même)', $production ? null : 'attention');
        if ($email = $this->option('email')) {
            try {
                Mail::raw("E-mail de test de l'outil Recouvrement (".config('app.url').").\nSi vous le recevez, l'envoi des e-mails fonctionne.", function ($m) use ($email) {
                    $m->to($email)->subject('Tahiry Recouvrement : e-mail de test');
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

    private function verifier(string $controle, bool $ok, string $detailOk, string $detailKo = '', ?string $niveauKo = null): void
    {
        $this->lignes[] = [$ok ? 'OK' : ($niveauKo ?? 'ERREUR'), $controle, $ok ? $detailOk : $detailKo];
    }

    private function joignable(string $nom, string $url): void
    {
        try {
            $statut = Http::timeout(10)->get($url)->status();
            $this->verifier($nom, $statut < 400, $url, "{$url} répond {$statut}");
        } catch (Throwable $e) {
            $this->verifier($nom, false, '', "{$url} injoignable : ".$e->getMessage());
        }
    }
}
