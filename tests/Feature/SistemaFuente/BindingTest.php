<?php

use App\Application\Actions\ListarPendientesFacturar;
use App\Application\SistemaFuente\LeeConsultasAbiertas;
use App\Application\SistemaFuente\LeeFacturasEmitidas;
use App\Application\SistemaFuente\LeeFacturasSinCuv;
use App\Application\SistemaFuente\LimitesConsultaFuente;
use App\Application\SistemaFuente\LeePendientesFacturar;
use App\Application\SistemaFuente\SistemaFuente;
use App\Domain\Compartido\Dinero;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use App\Providers\SistemaFuenteServiceProvider;
use Illuminate\Contracts\Container\BindingResolutionException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

it('RF-00.1 resuelve los contratos de lectura a la misma instancia de SistemaFuente', function () {
    $fuente = app(SistemaFuente::class);

    expect($fuente)->toBeInstanceOf(FakeSistemaFuente::class)
        ->and(app(LeePendientesFacturar::class))->toBe($fuente)
        ->and(app(LeeConsultasAbiertas::class))->toBe($fuente)
        ->and(app(LeeFacturasSinCuv::class))->toBe($fuente);
});

it('RF-00.1 las Actions leen de la implementación ligada a SistemaFuente', function () {
    // Un único punto de cambio: se reemplaza SistemaFuente y la Action lo recoge.
    $fuente = (new FakeSistemaFuente)->conPendientes(
        Sintetico::pendiente('REF-001', Sintetico::eps('EPS-A'), Dinero::pesos(10)),
    );
    app()->instance(SistemaFuente::class, $fuente);
    app()->instance(ClockInterface::class, new MockClock('2026-12-14 10:00:00', 'UTC'));

    $reporte = app(ListarPendientesFacturar::class)();

    expect($reporte->grupos)->toHaveCount(1)
        ->and($reporte->grupos[0]->eps->codigo)->toBe('EPS-A')
        ->and($reporte->grupos[0]->total->centavos)->toBe(1_000);
});

it('no liga el Fake fuera de local/testing', function (string $entorno) {
    $contratos = [
        SistemaFuente::class,
        LeePendientesFacturar::class,
        LeeConsultasAbiertas::class,
        LeeFacturasSinCuv::class,
        LeeFacturasEmitidas::class,
    ];

    // Simula el entorno: olvida lo ligado en testing y vuelve a registrar el provider.
    app()['env'] = $entorno;
    foreach ($contratos as $contrato) {
        unset(app()[$contrato]);
    }
    app()->register(SistemaFuenteServiceProvider::class, force: true);

    foreach ($contratos as $contrato) {
        expect(fn () => app($contrato))->toThrow(BindingResolutionException::class);
    }
})->with([
    'production' => 'production',
    'staging' => 'staging',
    'vacío' => '',
    'LOCAL en mayúsculas' => 'LOCAL',
]);

it('RF-00.1 resuelve LeeFacturasEmitidas a la misma instancia de SistemaFuente', function () {
    expect(app(LeeFacturasEmitidas::class))->toBe(app(SistemaFuente::class));
});

it('RF-02.6 el tope de días viene de config/sistema_fuente.php (31) y debe ser positivo', function () {
    expect(config('sistema_fuente.rango_max_dias'))->toBe(31)
        ->and(app(LimitesConsultaFuente::class)->rangoMaxDias)->toBe(31);

    config(['sistema_fuente.rango_max_dias' => 0]);
    expect(fn () => app(LimitesConsultaFuente::class))->toThrow(InvalidArgumentException::class);
});
