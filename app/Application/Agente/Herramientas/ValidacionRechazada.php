<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use InvalidArgumentException;

/**
 * Argumentos con forma válida pero rechazados por una regla de negocio
 * (RF-02.3/.5/.6). El catálogo devuelve su mensaje al LLM como error para que
 * Radi explique el motivo. Solo se construye con fábricas de texto fijo: nunca
 * repite la entrada (el máximo de días viene de config, no del LLM).
 */
final class ValidacionRechazada extends InvalidArgumentException
{
    public const FORMATO_FECHA = 'Una de las fechas no es válida. Usa fechas reales con formato AAAA-MM-DD. No se ejecutó la consulta.';

    public const INICIO_POSTERIOR_A_FIN = 'La fecha inicial es posterior a la fecha final. No se ejecutó la consulta.';

    private function __construct(string $mensaje)
    {
        parent::__construct($mensaje);
    }

    public static function formatoFecha(): self
    {
        return new self(self::FORMATO_FECHA);
    }

    public static function inicioPosteriorAFin(): self
    {
        return new self(self::INICIO_POSTERIOR_A_FIN);
    }

    public static function excedeMaximo(int $maxDias): self
    {
        return new self(sprintf(
            'El rango supera el máximo de %d días contando ambos extremos. Divide la consulta en rangos más cortos. No se ejecutó la consulta.',
            $maxDias,
        ));
    }
}
