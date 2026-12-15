<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use App\Domain\Facturacion\PendienteFacturar;

interface LeePendientesFacturar
{
    /**
     * @return list<PendienteFacturar>
     *
     * @throws FuenteNoDisponible
     */
    public function pendientesPorFacturar(): array;
}
