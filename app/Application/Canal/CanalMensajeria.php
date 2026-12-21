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

    /**
     * Texto con botones (0–3). Genérico: lo reutilizan las confirmaciones de Fase 3.
     *
     * @throws CanalNoDisponible
     */
    public function enviarTextoConBotones(string $identidad, string $texto, Boton ...$botones): void;

    /**
     * Acusa recibo de una pulsación (en canales que no lo exigen, no hace nada).
     *
     * @throws CanalNoDisponible
     */
    public function acusarPulsacion(PulsacionBoton $pulsacion): void;

    /** @throws CanalNoDisponible */
    public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void;
}
