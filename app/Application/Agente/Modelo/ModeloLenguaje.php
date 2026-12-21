<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

/**
 * Puerto hacia el LLM (ADR 0010 punto 1). Sin tipos del proveedor ni de Laravel.
 */
interface ModeloLenguaje
{
    /** @throws ModeloNoDisponible */
    public function responder(SolicitudModelo $solicitud): RespuestaModelo;
}
