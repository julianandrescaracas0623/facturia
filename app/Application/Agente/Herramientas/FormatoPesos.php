<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Domain\Compartido\Dinero;

/**
 * Dinero → "$ 1.234.567" (con ",56" si hay centavos), para que el LLM no haga
 * aritmética ni formatee montos por su cuenta.
 */
final class FormatoPesos
{
    public static function formatear(Dinero $dinero): string
    {
        $centavos = $dinero->centavos;
        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);
        $pesos = intdiv($absoluto, 100);
        $resto = $absoluto % 100;

        $texto = $signo.'$ '.number_format($pesos, 0, ',', '.');

        return $resto === 0 ? $texto : $texto.','.str_pad((string) $resto, 2, '0', STR_PAD_LEFT);
    }
}
