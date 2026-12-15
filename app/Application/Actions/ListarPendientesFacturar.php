<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTO\GrupoPendientesEps;
use App\Application\DTO\ReportePendientesFacturar;
use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Application\SistemaFuente\LeePendientesFacturar;
use App\Domain\Compartido\Dinero;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\PendienteFacturar;
use Psr\Clock\ClockInterface;

/**
 * RF-01.1 / RF-01.2: pendientes por facturar agrupados por EPS con su total.
 */
final class ListarPendientesFacturar
{
    public function __construct(
        private readonly LeePendientesFacturar $fuente,
        private readonly ClockInterface $reloj,
    ) {}

    /**
     * @throws FuenteNoDisponible
     */
    public function __invoke(?string $codigoEps = null): ReportePendientesFacturar
    {
        $consultadoEn = $this->reloj->now();

        /** @var array<string, array{eps: Eps, pendientes: list<PendienteFacturar>, total: Dinero}> $porEps */
        $porEps = [];

        foreach ($this->fuente->pendientesPorFacturar() as $pendiente) {
            $codigo = $pendiente->eps->codigo;

            if ($codigoEps !== null && $codigo !== $codigoEps) {
                continue;
            }

            $porEps[$codigo] ??= ['eps' => $pendiente->eps, 'pendientes' => [], 'total' => Dinero::cero()];
            $porEps[$codigo]['pendientes'][] = $pendiente;
            $porEps[$codigo]['total'] = $porEps[$codigo]['total']->sumar($pendiente->valor);
        }

        $grupos = array_map(
            fn (array $g) => new GrupoPendientesEps($g['eps'], $g['pendientes'], $g['total']),
            array_values($porEps),
        );

        return new ReportePendientesFacturar($grupos, $consultadoEn);
    }
}
