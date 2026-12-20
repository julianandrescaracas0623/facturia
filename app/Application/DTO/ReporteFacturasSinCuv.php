<?php

declare(strict_types=1);

namespace App\Application\DTO;

use DateTimeImmutable;

final readonly class ReporteFacturasSinCuv
{
    /**
     * @param  list<GrupoFacturasEps>  $grupos
     */
    public function __construct(
        public array $grupos,
        public DateTimeImmutable $consultadoEn,
    ) {}
}
