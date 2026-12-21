<?php

use App\Models\TurnoConversacion;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-06.14: purga del historial del agente vencido (vigencia en config/agente.php).
Schedule::command('model:prune', ['--model' => [TurnoConversacion::class]])->hourly();
