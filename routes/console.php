<?php

use App\Models\ReintentoPendiente;
use App\Models\TurnoConversacion;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-06.14: purga del historial del agente vencido (vigencia en config/agente.php).
// Cada 10 min, para que un turno no sobreviva mucho más allá de la vigencia.
// Requiere el cron `* * * * * php artisan schedule:run` (ver SETUP.md).
Schedule::command('model:prune', ['--model' => [TurnoConversacion::class]])->everyTenMinutes();

// ADR 0011: purga de botones "Reintentar" vencidos (vigencia en config/canal.php).
Schedule::command('model:prune', ['--model' => [ReintentoPendiente::class]])->everyTenMinutes();
