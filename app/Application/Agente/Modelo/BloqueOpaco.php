<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

/**
 * Bloque propio del proveedor (p. ej. razonamiento firmado). El motor no lo
 * interpreta: lo devuelve tal cual en la siguiente vuelta del mismo turno y
 * nunca lo guarda en el historial ni lo envía al usuario.
 */
final readonly class BloqueOpaco implements Bloque
{
    /**
     * @param  array<mixed>  $carga
     */
    public function __construct(
        public string $tipo,
        public array $carga,
    ) {}
}
