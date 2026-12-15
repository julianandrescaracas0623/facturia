<?php

declare(strict_types=1);

namespace App\Domain\Facturacion;

use App\Domain\Compartido\Dinero;
use App\Domain\Eps\Eps;
use DateTimeImmutable;

/**
 * Factura emitida. Sin datos de paciente.
 */
final readonly class Factura
{
    public function __construct(
        public string $numero,
        public Eps $eps,
        public Dinero $valor,
        public DateTimeImmutable $fechaEmision,
        public EstadoCuv $estadoCuv,
    ) {}

    public function tieneCuvEnviado(): bool
    {
        return $this->estadoCuv === EstadoCuv::Enviado;
    }
}
