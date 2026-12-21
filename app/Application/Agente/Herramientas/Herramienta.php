<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Agente\Modelo\DefinicionHerramienta;
use App\Application\SistemaFuente\FuenteNoDisponible;

/**
 * Herramienta de solo lectura expuesta al LLM (RF-06.5). Valida sus argumentos
 * en PHP (no confía en el LLM) y devuelve JSON con claves en lista blanca.
 */
interface Herramienta
{
    public function definicion(): DefinicionHerramienta;

    /**
     * @param  array<mixed>  $argumentos
     *
     * @throws ArgumentosInvalidos
     * @throws FuenteNoDisponible
     */
    public function ejecutar(array $argumentos): string;
}
