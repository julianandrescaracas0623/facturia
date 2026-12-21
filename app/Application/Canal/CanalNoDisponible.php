<?php

declare(strict_types=1);

namespace App\Application\Canal;

use RuntimeException;

/**
 * El canal falló. Mensaje genérico y sin excepción encadenada: la causa original
 * puede contener la URL con el token del bot (RF-11.10).
 */
final class CanalNoDisponible extends RuntimeException
{
    public static function alEnviar(): self
    {
        return new self('El canal de mensajería no pudo enviar el mensaje.');
    }

    public static function alDescargar(): self
    {
        return new self('El canal de mensajería no pudo entregar el archivo.');
    }

    public static function alConfigurar(): self
    {
        return new self('El canal de mensajería rechazó la configuración.');
    }
}
