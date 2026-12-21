<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Domain\Compartido\Dinero;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Utilidades de serialización de las herramientas. Cada herramienta arma sus
 * arreglos a mano con claves en lista blanca (nunca por reflexión ni toArray).
 */
final class Json
{
    /** @param  array<string, mixed>  $datos */
    public static function codificar(array $datos): string
    {
        return json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function instante(DateTimeImmutable $momento, string $zona): string
    {
        return $momento->setTimezone(new DateTimeZone($zona))->format(DATE_ATOM);
    }

    public static function fecha(DateTimeImmutable $fecha): string
    {
        return $fecha->format('Y-m-d');
    }

    /** @return array{valor_centavos: int, valor_texto: string} */
    public static function valor(Dinero $dinero): array
    {
        return ['valor_centavos' => $dinero->centavos, 'valor_texto' => FormatoPesos::formatear($dinero)];
    }

    /** @return array{total_centavos: int, total_texto: string} */
    public static function total(Dinero $dinero): array
    {
        return ['total_centavos' => $dinero->centavos, 'total_texto' => FormatoPesos::formatear($dinero)];
    }

    /**
     * Valida que no lleguen argumentos fuera de los permitidos.
     *
     * @param  array<mixed>  $argumentos
     * @param  list<string>  $permitidos
     *
     * @throws ArgumentosInvalidos
     */
    public static function soloClaves(array $argumentos, array $permitidos): void
    {
        foreach (array_keys($argumentos) as $clave) {
            if (! is_string($clave) || ! in_array($clave, $permitidos, true)) {
                throw ArgumentosInvalidos::crear();
            }
        }
    }
}
