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
    /** Máximo de caracteres de cada cadena que viene de la fuente. */
    public const MAX_CADENA = 200;

    /**
     * Toda cadena se sanea (UTF-8 inválido → U+FFFD) y se trunca a
     * MAX_CADENA caracteres: un dato roto o enorme de la fuente no tumba el
     * turno ni infla la solicitud al LLM.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function codificar(array $datos): string
    {
        array_walk_recursive($datos, function (mixed &$valor): void {
            if (is_string($valor)) {
                $valor = self::cadena($valor);
            }
        });

        return json_encode(
            $datos,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
    }

    public static function cadena(string $valor): string
    {
        if (! mb_check_encoding($valor, 'UTF-8')) {
            $valor = mb_scrub($valor, 'UTF-8');
        }

        return mb_strlen($valor, 'UTF-8') > self::MAX_CADENA ? mb_substr($valor, 0, self::MAX_CADENA, 'UTF-8') : $valor;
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
