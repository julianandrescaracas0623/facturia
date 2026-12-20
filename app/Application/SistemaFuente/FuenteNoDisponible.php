<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use RuntimeException;
use Throwable;

/**
 * El sistema fuente no respondió o falló durante una lectura (RF-00.2).
 * Los mensajes son genéricos: nunca incluyen URL, credenciales ni datos.
 */
final class FuenteNoDisponible extends RuntimeException
{
    public static function porFallo(?Throwable $causa = null): self
    {
        return new self('El sistema fuente no está disponible.', 0, $causa);
    }

    public static function porTiempoAgotado(): self
    {
        return new self('El sistema fuente no respondió a tiempo.');
    }
}
