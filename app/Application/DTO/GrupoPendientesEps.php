<?php

declare(strict_types=1);

namespace App\Application\DTO;

use App\Domain\Compartido\Dinero;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\PendienteFacturar;

final readonly class GrupoPendientesEps
{
    /**
     * @param  list<PendienteFacturar>  $pendientes
     */
    public function __construct(
        public Eps $eps,
        public array $pendientes,
        public Dinero $total,
    ) {}
}
