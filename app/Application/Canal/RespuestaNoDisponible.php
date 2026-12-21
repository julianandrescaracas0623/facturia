<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Respondedor de Fase 1 (T1): texto fijo, sin LLM.
 */
final class RespuestaNoDisponible implements Respondedor
{
    public const TEXTO = 'Radi aún no está disponible.';

    public function responder(MensajeEntrante $mensaje): string
    {
        return self::TEXTO;
    }
}
