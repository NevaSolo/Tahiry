<?php

use App\Services\RecapitulatifEcheances;
use App\Services\ServiceEcheancier;
use App\Services\ServicePromesses;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Promesses dont le délai (date promise + tolérance) est passé sans paiement suffisant : rompues ou tenues en partie
Artisan::command('recouvrement:promesses', function (ServicePromesses $promesses) {
    $this->info($promesses->evaluerOrganisation(seulementEchues: true).' promesse(s) mise(s) à jour.');
})->purpose('Met à jour le statut des promesses de paiement échues');

// Prêts avec échéancier : échéances arrivées à terme, pénalités du jour, statut (en cours / à jour)
Artisan::command('recouvrement:echeanciers', function (ServiceEcheancier $echeanciers) {
    $this->info($echeanciers->recalculerOrganisation().' prêt(s) recalculé(s).');
})->purpose('Recalcule les prêts gérés avec un échéancier (retards et pénalités du jour)');

// Battement du planificateur : prouve que le cron tourne (contrôlé par recouvrement:verifier-installation)
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put(\App\Console\Commands\VerifierInstallation::BATTEMENT, time(), now()->addDay()))
    ->everyMinute()->name('battement-planificateur');

Schedule::command('recouvrement:echeanciers')->dailyAt('05:15')->withoutOverlapping();
// E-mail du matin aux agents : échéances du jour, à rappeler et en retard (une fois par jour, seulement s'il y a à faire)
Artisan::command('recouvrement:recapitulatif-echeances', function (RecapitulatifEcheances $recapitulatif) {
    $b = $recapitulatif->envoyer();
    $this->info("{$b['envoyes']} e-mail(s) envoyé(s), {$b['ignores']} sans objet ou déjà envoyé(s), {$b['erreurs']} échec(s).");
})->purpose('Envoie à chaque agent le récapitulatif de ses échéances du jour');

// Pièces jointes des dossiers régularisés depuis plus de 90 jours : fichiers effacés, trace gardée dans l'historique
Artisan::command('recouvrement:purger-pieces', function (\App\Services\ServicePieces $pieces) {
    $this->info($pieces->purger().' pièce(s) effacée(s).');
})->purpose('Efface les pièces jointes des dossiers régularisés depuis plus de 90 jours');

Schedule::command('recouvrement:purger-pieces')->dailyAt('04:30')->withoutOverlapping();
Schedule::command('recouvrement:recapitulatif-echeances')->dailyAt('06:30')->withoutOverlapping();
Schedule::command('recouvrement:promesses')->dailyAt('05:30')->withoutOverlapping();
