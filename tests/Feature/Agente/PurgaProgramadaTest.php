<?php

use App\Models\TurnoConversacion;
use Illuminate\Console\Scheduling\Schedule;

it('RF-06.14 programa la purga del historial cada diez minutos', function () {
    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($evento) => str_contains($evento->command ?? '', 'model:prune')
            && str_contains($evento->command, class_basename(TurnoConversacion::class)));

    expect($eventos)->toHaveCount(1)
        ->and($eventos->first()->expression)->toBe('*/10 * * * *');
});
