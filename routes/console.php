<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('webhooks:sweep')->everyFiveMinutes()->name('webhooks-sweep')->withoutOverlapping();
Schedule::command('recordatorios:enviar')->dailyAt(config('recordatorios.hora_envio'))->name('recordatorios-enviar')->withoutOverlapping();
