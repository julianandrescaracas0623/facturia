<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

final readonly class BloqueTexto implements Bloque
{
    public function __construct(public string $texto) {}
}
