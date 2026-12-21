<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

final readonly class DefinicionHerramienta
{
    /**
     * @param  array<string, mixed>  $esquemaEntrada  JSON Schema del argumento.
     */
    public function __construct(
        public string $nombre,
        public string $descripcion,
        public array $esquemaEntrada,
    ) {}
}
