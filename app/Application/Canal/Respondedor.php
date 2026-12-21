<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Motor de respuesta (ADR 0010 punto 8). `responder()` devuelve el texto a
 * enviar o null si no hay nada que enviar (mensaje ya entregado o reclamado por
 * otra ejecución). `marcarEntregada()` se llama solo después de enviar con éxito.
 */
interface Respondedor
{
    public function responder(MensajeEntrante $mensaje): ?string;

    public function marcarEntregada(MensajeEntrante $mensaje): void;
}
