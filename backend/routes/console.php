<?php

use App\Domains\Taches\Actions\RappelerEcheances;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels des tâches arrivées à échéance ou en retard (phase 12a)
Artisan::command('taches:rappels', function (RappelerEcheances $rappels) {
    $this->info($rappels->executer().' rappel(s) envoyé(s).');
})->purpose('Prévient les assignés des tâches à échéance ou en retard');

Schedule::command('taches:rappels')->dailyAt('08:00');
