<?php

use App\Application\Actions\ListarPendientesFacturar;
use App\Application\DTO\ReportePendientesFacturar;
use App\Domain\Compartido\Dinero;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

function accionPendientes(FakeSistemaFuente $fuente): ListarPendientesFacturar
{
    return new ListarPendientesFacturar($fuente, new MockClock('2026-12-14 10:00:00', 'UTC'));
}

function fuenteConTresPendientes(): FakeSistemaFuente
{
    $epsA = Sintetico::eps('EPS-A');
    $epsB = Sintetico::eps('EPS-B');

    return (new FakeSistemaFuente)->conPendientes(
        Sintetico::pendiente('REF-001', $epsA, Dinero::pesos(100_000)),
        Sintetico::pendiente('REF-002', $epsA, Dinero::centavos(5_050)),   // 50,50 pesos
        Sintetico::pendiente('REF-003', $epsB, Dinero::pesos(200_000)),
    );
}

it('RF-01.1 agrupa los pendientes por EPS con la suma de sus valores', function () {
    $reporte = accionPendientes(fuenteConTresPendientes())();

    expect($reporte)->toBeInstanceOf(ReportePendientesFacturar::class)
        ->and($reporte->grupos)->toHaveCount(2);

    // No se asume el orden de los grupos: se indexan por código de EPS.
    $porEps = [];
    foreach ($reporte->grupos as $grupo) {
        $porEps[$grupo->eps->codigo] = $grupo;
    }

    expect($porEps)->toHaveKeys(['EPS-A', 'EPS-B'])
        ->and($porEps['EPS-A']->pendientes)->toHaveCount(2)
        ->and($porEps['EPS-A']->total->centavos)->toBe(10_000_000 + 5_050)
        ->and($porEps['EPS-B']->pendientes)->toHaveCount(1)
        ->and($porEps['EPS-B']->total->centavos)->toBe(20_000_000);
});

it('RF-01.1 devuelve reporte vacío si no hay pendientes', function () {
    $reporte = accionPendientes(new FakeSistemaFuente)();

    expect($reporte)->toBeInstanceOf(ReportePendientesFacturar::class)
        ->and($reporte->grupos)->toBeEmpty();
});

it('RF-01.2 filtrando por EPS devuelve solo los pendientes de esa EPS', function () {
    $reporte = accionPendientes(fuenteConTresPendientes())('EPS-A');

    expect($reporte->grupos)->toHaveCount(1)
        ->and($reporte->grupos[0]->eps->codigo)->toBe('EPS-A')
        ->and($reporte->grupos[0]->pendientes)->toHaveCount(2)
        ->and($reporte->grupos[0]->total->centavos)->toBe(10_005_050);
});

it('RF-01.2 filtrando por una EPS sin pendientes devuelve vacío', function () {
    $reporte = accionPendientes(fuenteConTresPendientes())('EPS-Z');

    expect($reporte->grupos)->toBeEmpty();
});
