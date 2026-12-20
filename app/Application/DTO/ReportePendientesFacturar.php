<?php

declare(strict_types=1);

namespace App\Application\DTO;

use DateTimeImmutable;

final readonly class ReportePendientesFacturar
{
    /**
     * @param  list<GrupoPendientesEps>  $grupos
     */
    public function __construct(
        public array $grupos,
        public DateTimeImmutable $consultadoEn,
    ) {}
}
