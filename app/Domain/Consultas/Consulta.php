<?php

declare(strict_types=1);

namespace App\Domain\Consultas;

use App\Domain\Eps\Eps;
use DateTimeImmutable;

/**
 * Consulta (atención) registrada en el sistema fuente. Sin datos de paciente.
 */
final readonly class Consulta
{
    public function __construct(
        public string $referencia,
        public Eps $eps,
        public DateTimeImmutable $fechaAtencion,
    ) {}
}
