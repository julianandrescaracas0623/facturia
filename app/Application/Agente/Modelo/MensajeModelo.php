<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

final readonly class MensajeModelo
{
    /**
     * @param  list<Bloque>  $bloques
     */
    public function __construct(
        public Rol $rol,
        public array $bloques,
    ) {}
}
