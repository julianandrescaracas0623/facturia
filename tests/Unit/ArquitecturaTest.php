<?php

use App\Application\Actions\ListarPendientesFacturar;
use App\Domain\Compartido\Dinero;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use App\Providers\SistemaFuenteServiceProvider;

// Guarda: una regla arch sobre un namespace vacío pasa "por vacía".
// Esta prueba obliga a que las capas existan para que las reglas signifiquen algo.
it('las capas Domain, Application e Infrastructure existen (las reglas arch no son vacías)', function () {
    expect(class_exists(Dinero::class))->toBeTrue()
        ->and(class_exists(ListarPendientesFacturar::class))->toBeTrue()
        ->and(class_exists(FakeSistemaFuente::class))->toBeTrue();
});

arch('RF-00.1 Application no depende de Infrastructure')
    ->expect('App\Application')
    ->not->toUse('App\Infrastructure');

arch('el dominio no depende de Laravel ni de capas externas')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'App\Application', 'App\Infrastructure']);

arch('Actions no dependen de Illuminate')
    ->expect('App\Application\Actions')
    ->not->toUse('Illuminate');

// BAJO-1: el Fake solo puede cablearse desde el provider (que lo restringe a local/testing).
arch('el Fake solo se usa en el provider de SistemaFuente')
    ->expect(FakeSistemaFuente::class)
    ->toOnlyBeUsedIn([SistemaFuenteServiceProvider::class]);
