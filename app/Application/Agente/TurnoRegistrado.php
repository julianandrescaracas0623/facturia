<?php

declare(strict_types=1);

namespace App\Application\Agente;

use DateTimeImmutable;

/**
 * Intercambio guardado: pregunta y respuesta ya filtradas (RF-16.15, RF-11.7).
 */
final readonly class TurnoRegistrado
{
    public function __construct(
        public string $pregunta,
        public string $respuesta,
        public ?DateTimeImmutable $entregadoEn,
        public DateTimeImmutable $creadoEn,
    ) {}

    public function fueEntregado(): bool
    {
        return $this->entregadoEn !== null;
    }
}
