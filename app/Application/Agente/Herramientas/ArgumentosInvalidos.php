<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use InvalidArgumentException;

/**
 * Argumentos del LLM que no cumplen el esquema. Mensaje genérico: nunca repite
 * los argumentos recibidos.
 */
final class ArgumentosInvalidos extends InvalidArgumentException
{
    public static function crear(): self
    {
        return new self('Argumentos inválidos para la herramienta.');
    }
}
