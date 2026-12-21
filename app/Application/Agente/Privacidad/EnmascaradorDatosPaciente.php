<?php

declare(strict_types=1);

namespace App\Application\Agente\Privacidad;

/**
 * Enmascara documento de identidad e historia clínica (RF-16.15 entrada,
 * RF-11.7 salida; ADR 0010 punto 6). Patrones fijos en código, no
 * configurables, para que no se puedan debilitar por `.env`.
 *
 * (a) 5–12 dígitos (con puntos, espacios o guiones) precedidos de un indicador
 *     de documento o historia (CC, TI, CE, PA, RC, NUIP, cédula, documento,
 *     identificación, HC, historia clínica…), sin distinguir mayúsculas ni tildes.
 * (b) 6–12 dígitos seguidos sin separadores, no precedidos de "$" ni de letra.
 *
 * Límites conocidos: no detecta nombres propios ni números con puntos sin
 * indicador (indistinguibles de un monto). Ver docs/security.md.
 */
final class EnmascaradorDatosPaciente
{
    public const OCULTO = '‹dato oculto›';

    private const INDICADOR = '(?<![\p{L}\p{N}])'
        .'(?:c\.?\s?c\.?|c[eé]dula(?:\s+de\s+(?:ciudadan[ií]a|extranjer[ií]a))?|t\.?\s?i\.?|c\.?\s?e\.?'
        .'|p\.?\s?a\.?|r\.?\s?c\.?|nuip|documento(?:\s+de\s+identidad)?|doc\.?|identificaci[oó]n'
        .'|h\.?\s?c\.?|historia(?:\s+cl[ií]nica)?)'
        .'(?!\p{L})'
        .'[\s:#.°º-]*(?:(?:n[uú]mero|nro|no|n)(?!\p{L})[\s:#.°º-]*)?';

    private const NUMERO_CON_INDICADOR = '(\d(?:[.\s-]?\d){4,11})(?!\d)';

    private const NUMERO_SUELTO = '/(?<![\p{L}\p{N}$])(?<!\$\s)(?<!\$\x{00A0})\d{6,12}(?!\d)/u';

    /**
     * @param  list<string>  $permitidos  identificadores que no se tapan (p. ej.
     *                                    números de factura devueltos por las herramientas en el turno).
     */
    public function enmascarar(string $texto, array $permitidos = []): string
    {
        $permitidos = array_fill_keys(array_map(self::soloDigitos(...), $permitidos), true);
        unset($permitidos['']);

        $conIndicador = preg_replace_callback(
            '/('.self::INDICADOR.')'.self::NUMERO_CON_INDICADOR.'/iu',
            fn (array $m) => isset($permitidos[self::soloDigitos($m[2])]) ? $m[0] : $m[1].self::OCULTO,
            $texto,
        );

        // Si el texto no es UTF-8 válido, preg_* devuelve null: se oculta todo
        // antes que dejar pasar un dato (falla cerrado).
        if ($conIndicador === null) {
            return self::OCULTO;
        }

        $resultado = preg_replace_callback(
            self::NUMERO_SUELTO,
            fn (array $m) => isset($permitidos[$m[0]]) ? $m[0] : self::OCULTO,
            $conIndicador,
        );

        return $resultado ?? self::OCULTO;
    }

    private static function soloDigitos(string $valor): string
    {
        return preg_replace('/\D+/', '', $valor) ?? '';
    }
}
