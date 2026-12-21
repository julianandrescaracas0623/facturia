<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

final readonly class SolicitudModelo
{
    /**
     * @param  list<MensajeModelo>  $mensajes
     * @param  list<DefinicionHerramienta>  $herramientas
     */
    public function __construct(
        public string $sistema,
        public array $mensajes,
        public array $herramientas,
    ) {}
}
