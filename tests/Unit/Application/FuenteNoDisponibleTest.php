<?php

use App\Application\Actions\ListarConsultasAbiertas;
use App\Application\Actions\ListarFacturasSinCuv;
use App\Application\Actions\ListarPendientesFacturar;
use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

it('RF-00.2 aborta el reporte sin datos parciales si la fuente no está disponible', function (string $accion) {
    // La fuente tiene datos, pero está caída: no debe filtrarse ninguno.
    $fuente = (new FakeSistemaFuente)
        ->conPendientes(Sintetico::pendiente())
        ->conConsultasAbiertas(Sintetico::consulta())
        ->conFacturas(Sintetico::factura())
        ->fallarConFuenteNoDisponible();

    $listar = new $accion($fuente, new MockClock('2026-12-14 10:00:00', 'UTC'));

    $reporte = null;
    try {
        $reporte = $listar();
    } catch (FuenteNoDisponible) {
        // esperado: la excepción se propaga y no se construye reporte.
    }

    expect($reporte)->toBeNull();
    expect(fn () => $listar())->toThrow(FuenteNoDisponible::class);
})->with([
    'ListarPendientesFacturar' => [ListarPendientesFacturar::class],
    'ListarConsultasAbiertas' => [ListarConsultasAbiertas::class],
    'ListarFacturasSinCuv' => [ListarFacturasSinCuv::class],
]);

it('FuenteNoDisponible distingue fallo de tiempo agotado y es RuntimeException', function () {
    expect(FuenteNoDisponible::porFallo())->toBeInstanceOf(RuntimeException::class)
        ->and(FuenteNoDisponible::porTiempoAgotado())->toBeInstanceOf(FuenteNoDisponible::class)
        ->and(FuenteNoDisponible::porFallo()->getMessage())
        ->not->toBe(FuenteNoDisponible::porTiempoAgotado()->getMessage());
});
