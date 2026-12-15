<?php

use App\Application\Actions\ListarConsultasAbiertas;
use App\Application\Actions\ListarFacturasSinCuv;
use App\Application\Actions\ListarPendientesFacturar;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

it('RF-00.4 sella cada reporte con la fecha y hora de consulta a la fuente', function (string $accion) {
    $reloj = new MockClock('2026-12-14 10:30:00', 'UTC');
    $fuente = (new FakeSistemaFuente)
        ->conPendientes(Sintetico::pendiente())
        ->conConsultasAbiertas(Sintetico::consulta())
        ->conFacturas(Sintetico::factura());

    $reporte = (new $accion($fuente, $reloj))();

    expect($reporte->consultadoEn)->toBeInstanceOf(DateTimeImmutable::class)
        ->and($reporte->consultadoEn->format(DATE_ATOM))->toBe('2026-12-14T10:30:00+00:00');

    // El sello sigue al reloj: una nueva consulta posterior lleva otra hora.
    $reloj->sleep(60);
    $otro = (new $accion($fuente, $reloj))();

    expect($otro->consultadoEn->format(DATE_ATOM))->toBe('2026-12-14T10:31:00+00:00');
})->with([
    'ListarPendientesFacturar' => [ListarPendientesFacturar::class],
    'ListarConsultasAbiertas' => [ListarConsultasAbiertas::class],
    'ListarFacturasSinCuv' => [ListarFacturasSinCuv::class],
]);
