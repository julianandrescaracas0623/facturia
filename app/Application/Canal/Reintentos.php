<?php

declare(strict_types=1);

namespace App\Application\Canal;

use DateTimeImmutable;

/**
 * Botones "Reintentar" pendientes (RF-00.6, RF-11.13–.15, ADR 0011).
 * Solo se guarda el hash del token y la pregunta ya filtrada.
 */
interface Reintentos
{
    /**
     * Registra un reintento para la pregunta ya filtrada, anula los pendientes
     * previos de esa identidad y devuelve el token opaco (base64url, 43 caracteres).
     */
    public function ofrecer(Canal $canal, string $identidad, string $preguntaFiltrada, DateTimeImmutable $ahora): string;

    /** Anula los pendientes de la identidad (llegó un mensaje nuevo). */
    public function anular(Canal $canal, string $identidad, DateTimeImmutable $ahora): void;

    /**
     * Consumo atómico de un solo uso, por el par (canal, identidad) y antes de
     * vencer. La misma pulsación repetida recibe el mismo mensaje sintético;
     * cualquier otro caso devuelve null.
     */
    public function consumir(PulsacionBoton $pulsacion, DateTimeImmutable $ahora): ?MensajeEntrante;
}
