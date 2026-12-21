<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Motor de respuesta. En T1 solo existe RespuestaNoDisponible; en T2 será el agente.
 */
interface Respondedor
{
    public function responder(MensajeEntrante $mensaje): string;
}
