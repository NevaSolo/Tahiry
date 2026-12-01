<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées (à lancer en production avec : php artisan schedule:work, ou une tâche cron
 * « * * * * * php artisan schedule:run »).
 */

// Alertes d'échéance des abonnements (J-30, J-7, J-1) : chaque matin à 7 h
Schedule::command('tahiry:alertes-echeance')
    ->dailyAt('07:00')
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
