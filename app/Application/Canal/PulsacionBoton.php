<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Pulsación de un botón, normalizada e independiente del canal (ADR 0011).
 * El token es la capacidad que el usuario presenta (no confiable hasta
 * consumirlo); `idPulsacion` es el id del canal, para acusar e idempotencia.
 * Serializable para la cola (que la guarda cifrada).
 */
final readonly class PulsacionBoton
{
    public function __construct(
        public Canal $canal,
        public string $identidad,
        public string $token,
        public string $idPulsacion,
    ) {}
}
