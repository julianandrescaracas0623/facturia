<?php

declare(strict_types=1);

namespace App\Domain\Eps;

use InvalidArgumentException;

/**
 * Entidad promotora de salud (pagador). Se identifica por su código.
 */
final readonly class Eps
{
    public function __construct(
        public string $codigo,
        public string $nombre,
    ) {
        if (trim($codigo) === '') {
            throw new InvalidArgumentException('El código de la EPS no puede estar vacío.');
        }

        if (trim($nombre) === '') {
            throw new InvalidArgumentException('El nombre de la EPS no puede estar vacío.');
        }
    }

    public function esLaMismaQue(self $otra): bool
    {
        return $this->codigo === $otra->codigo;
    }
}
