<?php

declare(strict_types=1);

namespace App\Application\Agente;

use InvalidArgumentException;

/**
 * Textos fijos del agente (inyectados desde config por el provider: Aplicación
 * no lee config()).
 */
final readonly class MensajesAgente
{
    public function __construct(
        public string $fueraDeAlcance,
        public string $cierreClinico,
        public string $llmNoDisponible,
        public string $fuenteNoDisponible,
        public string $sinRespuesta,
        public string $medioNoDisponible,
        public string $plazoAgotado,
    ) {
        foreach (get_object_vars($this) as $texto) {
            if (trim($texto) === '') {
                throw new InvalidArgumentException('Los mensajes fijos del agente no pueden estar vacíos.');
            }
        }
    }
}
