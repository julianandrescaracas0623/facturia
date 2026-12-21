<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use RuntimeException;

/**
 * El proveedor respondió con un 3xx (ADR 0010 11.8 bis punto 4). No implementa
 * las interfaces PSR-18 a propósito: así el SDK no la reintenta ni sigue la
 * redirección, y el adaptador la traduce a ModeloNoDisponible. El mensaje
 * nunca lleva el destino (`Location`).
 */
final class RedireccionRechazada extends RuntimeException
{
    public function __construct(int $estado)
    {
        parent::__construct("Redirección rechazada (HTTP {$estado}).");
    }
}
