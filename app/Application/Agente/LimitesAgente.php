<?php

declare(strict_types=1);

namespace App\Application\Agente;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Topes y parámetros del agente (inyectados desde config por el provider).
 */
final readonly class LimitesAgente
{
    public function __construct(
        public int $maxIteraciones = 5,
        public int $intercambiosMax = 5,
        public int $vigenciaMin = 60,
        public int $maxDetalle = 50,
        public string $zonaHoraria = 'America/Bogota',
        public int $maxLlamadasHerramienta = 8,
        public int $maxGrupos = 30,
        public int $plazoTurnoS = 210,
    ) {
        if ($maxIteraciones < 1 || $intercambiosMax < 0 || $vigenciaMin < 1 || $maxDetalle < 1
            || $maxLlamadasHerramienta < 1 || $maxGrupos < 1 || $plazoTurnoS < 1) {
            throw new InvalidArgumentException('Límites del agente inválidos.');
        }

        new DateTimeZone($zonaHoraria); // lanza si la zona no existe
    }
}
