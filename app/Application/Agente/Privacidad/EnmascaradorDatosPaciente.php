<?php

declare(strict_types=1);

namespace App\Application\Agente\Privacidad;

/**
 * Enmascara documento de identidad e historia clínica (RF-16.15 entrada,
 * RF-11.7 salida; ADR 0010 punto 6). Patrones fijos en código, no
 * configurables, para que no se puedan debilitar por `.env`.
 *
 * (a) 5–12 dígitos (con puntos, espacios o guiones) tras un indicador de
 *     documento o historia (CC, TI, CE, PA, RC, NUIP, ID, cédula, documento,
 *     identificación, "identificado con", "tarjeta de identidad", HC, historia
 *     clínica…), sin distinguir mayúsculas ni tildes. Entre indicador y número
 *     se admiten hasta 4 palabras cortas ("la cédula del paciente es …") y,
 *     tras el número, una lista corta ("cc 123456 y 654321").
 * (b) Pasaporte: código alfanumérico tras "pasaporte".
 * (c) Agrupación de miles tipo cédula (1.023.456.789, 52 123 456) no
 *     precedida de "$": los montos que arma el motor siempre llevan "$ ".
 * (d) 6–12 dígitos seguidos sin separadores, no precedidos de "$" ni de letra.
 *
 * Sin ReDoS: todos los cuantificadores son acotados y no hay repeticiones
 * anidadas abiertas (hay prueba de rendimiento con entradas adversas).
 *
 * Límites conocidos: no detecta nombres propios. Ver docs/security.md.
 */
final class EnmascaradorDatosPaciente
{
    public const OCULTO = '‹dato oculto›';

    private const SEPARADOR = '[\s:#.°º-]{0,8}';

    /** Hasta 4 palabras cortas, cada una seguida de un separador (no de dígitos). */
    private const PALABRAS = '(?:\s{1,3}\p{L}{1,12}(?=[\s:#.°º-])){0,4}';

    private const COLA_INDICADOR = '(?!\p{L})'.self::PALABRAS.self::SEPARADOR
        .'(?:(?:n[uú]mero|nro|no|n)(?!\p{L})'.self::SEPARADOR.')?';

    private const INDICADOR = '(?<![\p{L}\p{N}])'
        .'(?:c\.?\s?c\.?|c[eé]dulas?(?:\s+de\s+(?:ciudadan[ií]a|extranjer[ií]a))?|t\.?\s?i\.?|c\.?\s?e\.?'
        .'|p\.?\s?a\.?|r\.?\s?c\.?|nuip|i\.?d\.?|documentos?(?:\s+de\s+identidad)?|doc\.?'
        .'|identificaci[oó]n|identificad[oa]\s+con|tarjeta\s+de\s+identidad'
        .'|h\.?\s?c\.?|historias?(?:\s+cl[ií]nicas?)?)'
        .self::COLA_INDICADOR;

    /** 5–12 dígitos con separadores opcionales; una fecha ISO no cuenta. */
    private const NUMERO = '(?!\d{4}-\d{2}-\d{2}(?!\d))\d(?:[.,\s-]?\d){4,11}(?!\d)';

    private const LISTA = '(?:\s{0,3}(?:[,;]|\s(?:y|e|o))\s{0,3}'.self::NUMERO.'){0,10}';

    private const CON_INDICADOR = '/('.self::INDICADOR.')('.self::NUMERO.')('.self::LISTA.')/iu';

    private const PASAPORTE = '/((?<![\p{L}\p{N}])pasaportes?'.self::COLA_INDICADOR.')'
        .'([a-z]{0,3}\d[a-z0-9-]{3,14})(?![\p{L}\p{N}])/iu';

    private const MILES = '/(?<![\p{L}\p{N}$.,])(?<!\$\s)(?<!\$\x{00A0})\d{1,3}(?:[.,\s]\d{3}){2,3}(?!\d|[.,]\d)/u';

    private const NUMERO_SUELTO = '/(?<![\p{L}\p{N}$])(?<!\$\s)(?<!\$\x{00A0})\d{6,12}(?!\d)/u';

    /**
     * @param  list<string>  $permitidos  identificadores que no se tapan (p. ej.
     *                                    números de factura devueltos por las herramientas en el turno).
     */
    public function enmascarar(string $texto, array $permitidos = []): string
    {
        $permitidos = array_fill_keys(array_map(self::soloDigitos(...), $permitidos), true);
        unset($permitidos['']);

        $tapar = fn (string $numero): string => isset($permitidos[self::soloDigitos($numero)]) ? $numero : self::OCULTO;

        // Si el texto no es UTF-8 válido o PCRE falla, preg_* devuelve null: se
        // oculta todo antes que dejar pasar un dato (falla cerrado).
        $texto = preg_replace_callback(
            self::CON_INDICADOR,
            fn (array $m) => $m[1].$tapar($m[2]).self::taparLista($m[3], $tapar),
            $texto,
        );

        if ($texto !== null) {
            $texto = preg_replace_callback(self::PASAPORTE, fn (array $m) => $m[1].self::OCULTO, $texto);
        }

        if ($texto !== null) {
            $texto = preg_replace_callback(self::MILES, fn (array $m) => $tapar($m[0]), $texto);
        }

        if ($texto !== null) {
            $texto = preg_replace_callback(self::NUMERO_SUELTO, fn (array $m) => $tapar($m[0]), $texto);
        }

        return $texto ?? self::OCULTO;
    }

    /** @param  callable(string): string  $tapar */
    private static function taparLista(string $lista, callable $tapar): string
    {
        if ($lista === '') {
            return '';
        }

        return preg_replace_callback('/'.self::NUMERO.'/u', fn (array $m) => $tapar($m[0]), $lista) ?? self::OCULTO;
    }

    private static function soloDigitos(string $valor): string
    {
        return preg_replace('/\D+/', '', $valor) ?? '';
    }
}
