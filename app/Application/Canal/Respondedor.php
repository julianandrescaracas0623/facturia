<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Motor de respuesta (ADR 0010 punto 8, ADR 0011). `responder()` devuelve la
 * respuesta a enviar (texto y botones) o null si no hay nada que enviar
 * (mensaje ya entregado o reclamado por otra ejecución). `marcarEntregada()`
 * se llama solo después de enviar con éxito.
 */
interface Respondedor
{
    public function responder(MensajeEntrante $mensaje): ?Respuesta;

    public function marcarEntregada(MensajeEntrante $mensaje): void;
}
