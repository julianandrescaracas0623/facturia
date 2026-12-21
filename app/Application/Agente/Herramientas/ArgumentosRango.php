<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Domain\Compartido\MotivoRangoInvalido;
use App\Domain\Compartido\RangoFechas;
use App\Domain\Compartido\RangoFechasInvalido;
use DateTimeZone;

/**
 * Valida en PHP los argumentos `fecha_inicio`/`fecha_fin` de una herramienta
 * (el esquema `strict` no restringe el formato).
 */
final class ArgumentosRango
{
    private const CLAVES = ['fecha_inicio', 'fecha_fin'];

    private const LARGO_FECHA = 10;

    /**
     * @param  array<mixed>  $argumentos
     *
     * @throws ArgumentosInvalidos clave no permitida
     * @throws ValidacionRechazada fecha ausente, inválida o rango al revés
     */
    public static function leer(array $argumentos, DateTimeZone $zona): RangoFechas
    {
        Json::soloClaves($argumentos, self::CLAVES);

        foreach (self::CLAVES as $clave) {
            $valor = $argumentos[$clave] ?? null;
            if (! is_string($valor) || strlen($valor) > self::LARGO_FECHA) {
                throw ValidacionRechazada::formatoFecha();
            }
        }

        try {
            return RangoFechas::desdeTexto($argumentos['fecha_inicio'], $argumentos['fecha_fin'], $zona);
        } catch (RangoFechasInvalido $e) {
            throw self::traducir($e);
        }
    }

    public static function traducir(RangoFechasInvalido $e): ValidacionRechazada
    {
        return match ($e->motivo) {
            MotivoRangoInvalido::Formato => ValidacionRechazada::formatoFecha(),
            MotivoRangoInvalido::InicioPosteriorAFin => ValidacionRechazada::inicioPosteriorAFin(),
            MotivoRangoInvalido::ExcedeMaximo => ValidacionRechazada::excedeMaximo((int) $e->maxDias),
        };
    }
}
