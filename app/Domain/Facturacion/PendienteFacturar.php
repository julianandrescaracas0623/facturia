<?php

declare(strict_types=1);

namespace App\Domain\Facturacion;

use App\Domain\Compartido\Dinero;
use App\Domain\Eps\Eps;
use DateTimeImmutable;

/**
 * Servicio prestado aún no facturado. Sin datos de paciente: solo una
 * referencia opaca del sistema fuente.
 */
final readonly class PendienteFacturar
{
    public function __construct(
        public string $referencia,
        public Eps $eps,
        public Dinero $valor,
        public DateTimeImmutable $fechaServicio,
    ) {}
}
