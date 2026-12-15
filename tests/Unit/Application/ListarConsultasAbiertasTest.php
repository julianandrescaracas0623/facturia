<?php

use App\Application\Actions\ListarConsultasAbiertas;
use App\Application\DTO\ReporteConsultasAbiertas;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

it('RF-03.1 lista las consultas abiertas que entrega la fuente', function () {
    $c1 = Sintetico::consulta('CON-001', Sintetico::eps('EPS-A'));
    $c2 = Sintetico::consulta('CON-002', Sintetico::eps('EPS-B'));

    $fuente = (new FakeSistemaFuente)->conConsultasAbiertas($c1, $c2);
    $reporte = (new ListarConsultasAbiertas($fuente, new MockClock('2026-12-14 10:00:00', 'UTC')))();

    expect($reporte)->toBeInstanceOf(ReporteConsultasAbiertas::class)
        ->and($reporte->consultas)->toHaveCount(2)
        ->and(array_map(fn ($c) => $c->referencia, $reporte->consultas))
        ->toEqualCanonicalizing(['CON-001', 'CON-002']);
});
