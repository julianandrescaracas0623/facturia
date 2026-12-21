<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use App\Domain\Compartido\RangoFechas;
use App\Domain\Facturacion\Factura;

interface LeeFacturasEmitidas
{
    /**
     * Facturas con fecha de emisión dentro del rango (extremos incluidos), con
     * y sin CUV. Sin datos de facturador (RN-07). La Action filtra de nuevo
     * por rango para no depender de que la fuente lo haga bien.
     *
     * @return list<Factura>
     *
     * @throws FuenteNoDisponible
     */
    public function facturasEmitidas(RangoFechas $rango): array;
}
