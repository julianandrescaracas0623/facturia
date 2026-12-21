<?php

declare(strict_types=1);

namespace App\Domain\Compartido;

use InvalidArgumentException;

/**
 * Rango de fechas rechazado. Mensajes genéricos: nunca repiten la entrada.
 */
final class RangoFechasInvalido extends InvalidArgumentException
{
    private function __construct(
        public readonly MotivoRangoInvalido $motivo,
        string $mensaje,
        public readonly ?int $maxDias = null,
    ) {
        parent::__construct($mensaje);
    }

    public static function formato(): self
    {
        return new self(MotivoRangoInvalido::Formato, 'Fecha con formato inválido o inexistente.');
    }

    public static function inicioPosteriorAFin(): self
    {
        return new self(MotivoRangoInvalido::InicioPosteriorAFin, 'La fecha inicial es posterior a la final.');
    }

    public static function excedeMaximo(int $maxDias): self
    {
        return new self(MotivoRangoInvalido::ExcedeMaximo, 'El rango supera el máximo de días permitido.', $maxDias);
    }
}
