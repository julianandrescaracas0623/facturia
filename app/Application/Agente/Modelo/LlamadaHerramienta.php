<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

/**
 * Petición del LLM para ejecutar una herramienta. Los argumentos vienen del LLM:
 * no son confiables y la herramienta los revalida.
 */
final readonly class LlamadaHerramienta implements Bloque
{
    /**
     * @param  array<mixed>  $argumentos
     */
    public function __construct(
        public string $id,
        public string $nombre,
        public array $argumentos = [],
    ) {}
}
