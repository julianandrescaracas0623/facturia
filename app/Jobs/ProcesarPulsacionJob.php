<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Canal\Actions\ProcesarPulsacionBoton;
use App\Application\Canal\PulsacionBoton;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Procesa la pulsación de un botón fuera del webhook (RF-11.12, ADR 0011).
 * Cifrado en la cola: el token es una capacidad. El acuse al canal lo hace la
 * acción, no el webhook. Mismos límites que ProcesarMensajeJob; los
 * reintentos son seguros (el consumo reconoce la misma pulsación y el
 * reproceso usa la idempotencia de RF-06.11).
 */
final class ProcesarPulsacionJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly PulsacionBoton $pulsacion) {}

    public function handle(ProcesarPulsacionBoton $procesar): void
    {
        $procesar($this->pulsacion);
    }

    /** Solo metadatos: nunca el token ni el mensaje de la excepción. */
    public function failed(?Throwable $error): void
    {
        Log::channel('seguridad')->error('Falló el procesamiento de una pulsación de botón.', [
            'canal' => $this->pulsacion->canal->value,
            'error' => $error === null ? null : $error::class,
        ]);
    }
}
