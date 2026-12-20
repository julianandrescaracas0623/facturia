<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTO\GrupoFacturasEps;
use App\Application\DTO\ReporteFacturasSinCuv;
use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Application\SistemaFuente\LeeFacturasSinCuv;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\Factura;
use Psr\Clock\ClockInterface;

/**
 * RF-04.1: facturas sin envío de CUV agrupadas por EPS.
 */
final class ListarFacturasSinCuv
{
    public function __construct(
        private readonly LeeFacturasSinCuv $fuente,
        private readonly ClockInterface $reloj,
    ) {}

    /**
     * @throws FuenteNoDisponible
     */
    public function __invoke(): ReporteFacturasSinCuv
    {
        $consultadoEn = $this->reloj->now();

        /** @var array<string, array{eps: Eps, facturas: list<Factura>}> $porEps */
        $porEps = [];

        foreach ($this->fuente->facturasSinCuv() as $factura) {
            if ($factura->tieneCuvEnviado()) {
                continue;
            }

            $codigo = $factura->eps->codigo;
            $porEps[$codigo] ??= ['eps' => $factura->eps, 'facturas' => []];
            $porEps[$codigo]['facturas'][] = $factura;
        }

        $grupos = array_map(
            fn (array $g) => new GrupoFacturasEps($g['eps'], $g['facturas']),
            array_values($porEps),
        );

        return new ReporteFacturasSinCuv($grupos, $consultadoEn);
    }
}
