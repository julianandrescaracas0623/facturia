<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Puerto del canal de mensajería (ADR 0009, RF-17.1). Los adaptadores viven en
 * Infraestructura; la aplicación solo conoce este contrato.
 */
interface CanalMensajeria
{
    public function canal(): Canal;

    /** @throws CanalNoDisponible */
    public function enviarTexto(string $identidad, string $texto): void;

    /** @throws CanalNoDisponible */
    public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void;
}
