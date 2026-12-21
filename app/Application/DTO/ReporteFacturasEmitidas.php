<?php

declare(strict_types=1);

namespace App\Application\DTO;

use App\Domain\Compartido\RangoFechas;
use DateTimeImmutable;

final readonly class ReporteFacturasEmitidas
{
    /**
     * @param  list<GrupoEmitidasEps>  $grupos
     */
    public function __construct(
        public array $grupos,
        public RangoFechas $rango,
        public DateTimeImmutable $consultadoEn,
    ) {}
}
