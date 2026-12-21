<?php

declare(strict_types=1);

namespace App\Application\Canal;

use InvalidArgumentException;

/**
 * Lo que el motor pide enviar: texto y de 0 a 3 botones (ADR 0011).
 */
final readonly class Respuesta
{
    public const MAX_BOTONES = 3;

    /** @param  list<Boton>  $botones */
    public function __construct(
        public string $texto,
        public array $botones = [],
    ) {
        if (count($botones) > self::MAX_BOTONES) {
            throw new InvalidArgumentException('Una respuesta admite como máximo 3 botones.');
        }

        foreach ($botones as $boton) {
            if (! $boton instanceof Boton) {
                throw new InvalidArgumentException('Los botones de la respuesta deben ser Boton.');
            }
        }
    }

    public function tieneBotones(): bool
    {
        return $this->botones !== [];
    }
}
