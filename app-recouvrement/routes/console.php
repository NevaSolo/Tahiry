<?php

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

Schedule::command('recouvrement:promesses')->dailyAt('05:30')->withoutOverlapping();
