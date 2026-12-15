<?php

declare(strict_types=1);

namespace App\Application\DTO;

use App\Domain\Consultas\Consulta;
use DateTimeImmutable;

final readonly class ReporteConsultasAbiertas
{
    /**
     * @param  list<Consulta>  $consultas
     */
    public function __construct(
        public array $consultas,
        public DateTimeImmutable $consultadoEn,
    ) {}
}
