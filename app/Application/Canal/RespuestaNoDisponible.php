<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Respondedor sin LLM: texto fijo. Se usa cuando no hay modelo configurado
 * (falla cerrado, ADR 0010 punto 2).
 */
final class RespuestaNoDisponible implements Respondedor
{
    public const TEXTO = 'Radi aún no está disponible.';

    public function responder(MensajeEntrante $mensaje): ?Respuesta
    {
        return new Respuesta(self::TEXTO);
    }

    public function marcarEntregada(MensajeEntrante $mensaje): void
    {
        // Sin estado: no hay nada que marcar.
    }
}
