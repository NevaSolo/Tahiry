<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées (à lancer en production avec : php artisan schedule:work, ou une tâche cron
 * « * * * * * php artisan schedule:run »).
 */

// Battements : le planificateur (chaque minute) et la file d'attente (toutes les 5 minutes) prouvent qu'ils tournent
// (contrôlés par php artisan tahiry:verifier-installation)
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put(\App\Console\Commands\VerifierInstallation::BATTEMENT_PLANIFICATEUR, time(), now()->addDay()))
    ->everyMinute()->name('battement-planificateur')->onOneServer();
Schedule::job(new \App\Jobs\BattementFile)->everyFiveMinutes()->name('battement-file')->onOneServer();

// Alertes d'échéance des abonnements (J-30, J-7, J-1) : chaque matin à 7 h
Schedule::command('tahiry:alertes-echeance')
    ->dailyAt('07:00')
    ->timezone('Indian/Antananarivo')
    ->withoutOverlapping()
    ->onOneServer();

// Abonnements dont le délai de grâce vient de s'écouler : webhook subscription.expired aux outils, chaque nuit
Schedule::command('tahiry:verifier-abonnements')
    ->dailyAt('00:30')
    ->timezone('Indian/Antananarivo')
    ->withoutOverlapping()
    ->onOneServer();

// Journal d'audit : suppression des entrées de plus de 12 mois, le 2 de chaque mois
Schedule::command('tahiry:purger-journal')
    ->monthlyOn(2, '03:00')
    ->timezone('Indian/Antananarivo')
    ->onOneServer();

// Factures d'abonnement du mois : le 1er à 6 h (heure d'Antananarivo)
Schedule::command('tahiry:generer-factures')
    ->monthlyOn(1, '06:00')
    ->timezone('Indian/Antananarivo')
    ->withoutOverlapping()
    ->onOneServer();

// Cloche (F-40) : historique allégé chaque mois
Schedule::command('tahiry:purger-notifications')
    ->monthlyOn(2, '03:30')
    ->timezone('Indian/Antananarivo')
    ->withoutOverlapping()
    ->onOneServer();

// État des outils (F-14) : contrôle de santé chaque minute
Schedule::command('tahiry:verifier-sante')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Annonces programmées (F-15) : envoi dans la cloche à leur heure de début
Schedule::command('tahiry:diffuser-annonces')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
