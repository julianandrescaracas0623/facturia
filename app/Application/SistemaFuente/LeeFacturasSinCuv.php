<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use App\Domain\Facturacion\Factura;

interface LeeFacturasSinCuv
{
    /**
     * Facturas candidatas a no tener CUV enviado. La Action filtra de nuevo
     * por estado para no depender de que la fuente lo haga bien.
     *
     * @return list<Factura>
     *
     * @throws FuenteNoDisponible
     */
    public function facturasSinCuv(): array;
}
