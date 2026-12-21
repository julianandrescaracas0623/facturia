<?php

declare(strict_types=1);

namespace App\Application\Canal;

use InvalidArgumentException;

/**
 * Botón neutral al canal (ADR 0011). La etiqueta cabe en un botón de respuesta
 * de WhatsApp (1–20 caracteres); el token es un identificador opaco de 32 bytes
 * en base64url que el motor busca en sus propias tablas, nunca un dato de negocio.
 */
final readonly class Boton
{
    public const FORMATO_TOKEN = '/^[A-Za-z0-9_-]{43}\z/';

    public function __construct(
        public string $etiqueta,
        public string $token,
    ) {
        $largo = mb_strlen($etiqueta);
        if ($largo < 1 || $largo > 20) {
            throw new InvalidArgumentException('La etiqueta del botón debe tener entre 1 y 20 caracteres.');
        }

        if (preg_match(self::FORMATO_TOKEN, $token) !== 1) {
            throw new InvalidArgumentException('El identificador del botón no tiene el formato esperado.');
        }
    }

    public static function tokenValido(mixed $valor): bool
    {
        return is_string($valor) && preg_match(self::FORMATO_TOKEN, $valor) === 1;
    }
}
