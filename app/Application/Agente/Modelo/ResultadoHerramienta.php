<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

/**
 * Resultado de una herramienta, entregado al LLM como dato (RF-06.8).
 */
final readonly class ResultadoHerramienta implements Bloque
{
    public function __construct(
        public string $idLlamada,
        public string $contenido,
        public bool $esError = false,
    ) {}
}
