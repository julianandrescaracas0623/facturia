<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTO\GrupoEmitidasEps;
use App\Application\DTO\ReporteFacturasEmitidas;
use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Application\SistemaFuente\LeeFacturasEmitidas;
use App\Application\SistemaFuente\LimitesConsultaFuente;
use App\Domain\Compartido\Dinero;
use App\Domain\Compartido\RangoFechas;
use App\Domain\Compartido\RangoFechasInvalido;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\Factura;
use Psr\Clock\ClockInterface;

/**
 * RF-02.1: facturas emitidas en un rango, agrupadas por EPS con cantidad y
 * total. El tope de días (RF-02.6) se verifica antes de leer la fuente.
 */
final class ListarFacturasEmitidas
{
    public function __construct(
        private readonly LeeFacturasEmitidas $fuente,
        private readonly LimitesConsultaFuente $limites,
        private readonly ClockInterface $reloj,
    ) {}

    /**
     * @throws RangoFechasInvalido
     * @throws FuenteNoDisponible
     */
    public function __invoke(RangoFechas $rango): ReporteFacturasEmitidas
    {
        $this->limites->verificar($rango);

        $consultadoEn = $this->reloj->now();

        /** @var array<string, array{eps: Eps, facturas: list<Factura>, total: Dinero}> $porEps */
        $porEps = [];

        foreach ($this->fuente->facturasEmitidas($rango) as $factura) {
            // Defensa: no se confía en que la fuente respete el rango.
            if (! $rango->contiene($factura->fechaEmision)) {
                continue;
            }

            $codigo = $factura->eps->codigo;
            $porEps[$codigo] ??= ['eps' => $factura->eps, 'facturas' => [], 'total' => Dinero::cero()];
            $porEps[$codigo]['facturas'][] = $factura;
            $porEps[$codigo]['total'] = $porEps[$codigo]['total']->sumar($factura->valor);
        }

        $grupos = array_map(
            fn (array $g) => new GrupoEmitidasEps($g['eps'], $g['facturas'], $g['total']),
            array_values($porEps),
        );

        return new ReporteFacturasEmitidas($grupos, $rango, $consultadoEn);
    }
}
