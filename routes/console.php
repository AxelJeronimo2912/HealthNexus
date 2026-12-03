<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('alertas:generar')->hourly();
Schedule::command('sla:generar --dias=30')->daily();
// Telescope guarda entradas en la base de datos: se conservan solo 48 horas.
Schedule::command('telescope:prune --hours=48')->daily();