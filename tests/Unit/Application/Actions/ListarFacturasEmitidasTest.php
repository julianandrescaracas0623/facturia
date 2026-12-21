<?php

use App\Application\Actions\ListarFacturasEmitidas;
use App\Application\DTO\ReporteFacturasEmitidas;
use App\Application\SistemaFuente\LeeFacturasEmitidas;
use App\Application\SistemaFuente\LimitesConsultaFuente;
use App\Domain\Compartido\Dinero;
use App\Domain\Compartido\MotivoRangoInvalido;
use App\Domain\Compartido\RangoFechas;
use App\Domain\Compartido\RangoFechasInvalido;
use App\Domain\Facturacion\EstadoCuv;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Symfony\Component\Clock\MockClock;
use Tests\Support\FuenteEspia;
use Tests\Support\Sintetico;

function accionEmitidas(LeeFacturasEmitidas $fuente, int $max = 31): ListarFacturasEmitidas
{
    return new ListarFacturasEmitidas(
        fuente: $fuente,
        limites: new LimitesConsultaFuente($max),
        reloj: new MockClock('2026-12-14 10:00:00', 'UTC'),
    );
}

it('RF-02.1 lista las facturas emitidas en el rango agrupadas por EPS con cantidad y total', function () {
    $a = Sintetico::eps('EPS-A');
    $b = Sintetico::eps('EPS-B');
    $fuente = (new FakeSistemaFuente)->conFacturas(
        Sintetico::factura('FAC-001', $a, Dinero::centavos(12_345_67), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-01 00:00:00')), // extremo inicial
        Sintetico::factura('FAC-002', $a, Dinero::centavos(100_01), EstadoCuv::Enviado, Sintetico::bogota('2026-12-31 23:59:59')),      // extremo final, con CUV
        Sintetico::factura('FAC-003', $b, Dinero::pesos(50_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-15 12:00:00')),
        Sintetico::factura('FAC-NOV', $b, Dinero::pesos(999), EstadoCuv::SinEnviar, Sintetico::bogota('2026-11-30 23:30:00')),        // 04:30 UTC del 1.º: es noviembre
        Sintetico::factura('FAC-ENE', $b, Dinero::pesos(999), EstadoCuv::SinEnviar, Sintetico::bogota('2027-01-01 00:00:00')),
    );

    $reporte = accionEmitidas($fuente)(Sintetico::rango('2026-12-01', '2026-12-31'));

    expect($reporte)->toBeInstanceOf(ReporteFacturasEmitidas::class)
        ->and($reporte->grupos)->toHaveCount(2)
        ->and($reporte->rango->dias())->toBe(31)
        ->and($reporte->consultadoEn->format('Y-m-d H:i'))->toBe('2026-12-14 10:00');

    $porEps = [];
    foreach ($reporte->grupos as $g) {
        $porEps[$g->eps->codigo] = $g;
    }
    expect(array_map(fn ($f) => $f->numero, $porEps['EPS-A']->facturas))->toEqualCanonicalizing(['FAC-001', 'FAC-002'])
        ->and($porEps['EPS-A']->total->centavos)->toBe(12_345_67 + 100_01)
        ->and(array_map(fn ($f) => $f->numero, $porEps['EPS-B']->facturas))->toBe(['FAC-003'])
        ->and($porEps['EPS-B']->total->centavos)->toBe(5_000_000);
});

it('RF-02.1 vuelve a filtrar por rango las facturas que la fuente devuelva de más', function () {
    $dentro = Sintetico::factura('FAC-IN', null, null, EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-10 08:00:00'));
    $fuera = Sintetico::factura('FAC-OUT', null, null, EstadoCuv::SinEnviar, Sintetico::bogota('2026-10-10 08:00:00'));
    $descuidada = new class($dentro, $fuera) implements LeeFacturasEmitidas
    {
        public function __construct(private $a, private $b) {}

        public function facturasEmitidas(RangoFechas $rango): array
        {
            return [$this->a, $this->b];
        }
    };

    $reporte = accionEmitidas($descuidada)(Sintetico::rango('2026-12-01', '2026-12-31'));

    expect($reporte->grupos)->toHaveCount(1)
        ->and(array_map(fn ($f) => $f->numero, $reporte->grupos[0]->facturas))->toBe(['FAC-IN']);
});

it('RF-02.6 rechaza un rango que supera el tope de días sin consultar la fuente', function () {
    $espia = new FuenteEspia((new FakeSistemaFuente)->conFacturas(Sintetico::factura()));

    // 31 días exactos pasan.
    accionEmitidas($espia, 31)(Sintetico::rango('2026-01-01', '2026-01-31'));
    expect($espia->lecturas)->toBe(1);

    // 32 días: se rechaza antes de leer.
    try {
        accionEmitidas($espia, 31)(Sintetico::rango('2026-01-01', '2026-02-01'));
        $this->fail('Debió lanzar RangoFechasInvalido.');
    } catch (RangoFechasInvalido $e) {
        expect($e->motivo)->toBe(MotivoRangoInvalido::ExcedeMaximo)
            ->and($e->maxDias)->toBe(31)
            ->and($espia->lecturas)->toBe(1);
    }

    // El tope sale de la configuración inyectada, no de una constante.
    try {
        accionEmitidas($espia, 10)(Sintetico::rango('2026-01-01', '2026-01-11'));
        $this->fail('Debió lanzar RangoFechasInvalido.');
    } catch (RangoFechasInvalido $e) {
        expect($e->maxDias)->toBe(10)->and($espia->lecturas)->toBe(1);
    }
});

it('RF-02.6 el tope de días debe ser al menos 1', function (int $max) {
    new LimitesConsultaFuente($max);
})->with([0, -5])->throws(InvalidArgumentException::class);
