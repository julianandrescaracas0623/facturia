<?php

declare(strict_types=1);

namespace App\Application\DTO;

use App\Domain\Compartido\Dinero;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\Factura;

final readonly class GrupoEmitidasEps
{
    /**
     * @param  list<Factura>  $facturas
     */
    public function __construct(
        public Eps $eps,
        public array $facturas,
        public Dinero $total,
    ) {}
}
