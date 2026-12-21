<?php

declare(strict_types=1);

namespace App\Domain\Compartido;

/**
 * Por qué se rechazó un rango de fechas (RF-02.3, RF-02.5, RF-02.6).
 */
enum MotivoRangoInvalido
{
    case Formato;
    case InicioPosteriorAFin;
    case ExcedeMaximo;
}
