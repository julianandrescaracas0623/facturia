<?php

use App\Application\Actions\ListarFacturasSinCuv;
use App\Application\DTO\ReporteFacturasSinCuv;
use App\Application\SistemaFuente\LeeFacturasSinCuv;
use App\Domain\Facturacion\EstadoCuv;
use App\Domain\Facturacion\Factura;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\Sintetico;

function accionFacturasSinCuv(FakeSistemaFuente $fuente): ListarFacturasSinCuv
{
    return new ListarFacturasSinCuv($fuente, new MockClock('2026-12-14 10:00:00', 'UTC'));
}

it('RF-04.1 lista las facturas sin envío de CUV agrupadas por EPS', function () {
    $epsA = Sintetico::eps('EPS-A');
    $epsB = Sintetico::eps('EPS-B');

    $fuente = (new FakeSistemaFuente)->conFacturas(
        Sintetico::factura('FAC-001', $epsA),
        Sintetico::factura('FAC-002', $epsA),
        Sintetico::factura('FAC-003', $epsB),
    );

    $reporte = accionFacturasSinCuv($fuente)();

    expect($reporte)->toBeInstanceOf(ReporteFacturasSinCuv::class)
        ->and($reporte->grupos)->toHaveCount(2);

    $porEps = [];
    foreach ($reporte->grupos as $grupo) {
        $porEps[$grupo->eps->codigo] = array_map(fn ($f) => $f->numero, $grupo->facturas);
    }

    expect($porEps)->toHaveKeys(['EPS-A', 'EPS-B'])
        ->and($porEps['EPS-A'])->toEqualCanonicalizing(['FAC-001', 'FAC-002'])
        ->and($porEps['EPS-B'])->toBe(['FAC-003']);
});

it('RF-04.1 excluye las facturas con CUV ya enviado', function () {
    $eps = Sintetico::eps('EPS-A');
    $enviada = Sintetico::factura('FAC-001', $eps, estadoCuv: EstadoCuv::Enviado);
    $pendiente = Sintetico::factura('FAC-002', $eps, estadoCuv: EstadoCuv::SinEnviar);

    expect($enviada->tieneCuvEnviado())->toBeTrue()
        ->and($pendiente->tieneCuvEnviado())->toBeFalse();

    $reporte = accionFacturasSinCuv(
        (new FakeSistemaFuente)->conFacturas($enviada, $pendiente)
    )();

    $numeros = [];
    foreach ($reporte->grupos as $grupo) {
        foreach ($grupo->facturas as $factura) {
            $numeros[] = $factura->numero;
        }
    }

    expect($numeros)->toBe(['FAC-002']);
});

it('RF-04.1 descarta facturas con CUV enviado aunque la fuente las devuelva', function () {
    $enviada = Sintetico::factura('FAC-001', Sintetico::eps('EPS-A'), estadoCuv: EstadoCuv::Enviado);
    $pendiente = Sintetico::factura('FAC-002', Sintetico::eps('EPS-B'), estadoCuv: EstadoCuv::SinEnviar);

    $fuenteDescuidada = new class($enviada, $pendiente) implements LeeFacturasSinCuv
    {
        public function __construct(private Factura $enviada, private Factura $pendiente) {}

        public function facturasSinCuv(): array
        {
            return [$this->enviada, $this->pendiente];
        }
    };

    $reporte = (new ListarFacturasSinCuv($fuenteDescuidada, new MockClock('2026-12-14 10:00:00', 'UTC')))();

    $porEps = [];
    foreach ($reporte->grupos as $grupo) {
        $porEps[$grupo->eps->codigo] = array_map(fn ($f) => $f->numero, $grupo->facturas);
    }

    expect($reporte->grupos)->toHaveCount(1)
        ->and($porEps)->toBe(['EPS-B' => ['FAC-002']])
        ->and($porEps)->not->toHaveKey('EPS-A');
});
