<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use App\Domain\Compartido\RangoFechas;
use App\Domain\Compartido\RangoFechasInvalido;
use InvalidArgumentException;

/**
 * Topes de las consultas a la fuente (inyectados desde config por el
 * provider; cambian solo por PR, nunca por `.env` ni por el LLM).
 */
final readonly class LimitesConsultaFuente
{
    public function __construct(public int $rangoMaxDias = 31)
    {
        if ($rangoMaxDias < 1) {
            throw new InvalidArgumentException('El tope de días del rango debe ser al menos 1.');
        }
    }

    /**
     * RF-02.6: el rango no supera el tope de días.
     *
     * @throws RangoFechasInvalido
     */
    public function verificar(RangoFechas $rango): void
    {
        if ($rango->dias() > $this->rangoMaxDias) {
            throw RangoFechasInvalido::excedeMaximo($this->rangoMaxDias);
        }
    }
}
