<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\MensajeEntrante;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Procesa un mensaje del canal fuera de la solicitud del webhook (RF-11.12).
 * Cifrado en la cola: la carga lleva texto del usuario. En fallo no se envía
 * al usuario ningún detalle del error.
 *
 * Reintentos seguros (ADR 0010 punto 8): el agente no vuelve a llamar al LLM
 * para un mensaje ya respondido. `timeout` (300 s) debe ser menor que el
 * `retry_after` de la conexión (360 s) o la cola lo relanzaría en paralelo.
 */
final class ProcesarMensajeJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly MensajeEntrante $mensaje) {}

    public function handle(ProcesarMensajeEntrante $procesar): void
    {
        $procesar($this->mensaje);
    }

    /** Solo metadatos: nunca el texto ni el mensaje de la excepción. */
    public function failed(?Throwable $error): void
    {
        Log::channel('seguridad')->error('Falló el procesamiento de un mensaje del canal.', [
            'canal' => $this->mensaje->canal->value,
            'tipo' => $this->mensaje->tipo->value,
            'id_mensaje' => $this->mensaje->idMensaje,
            'error' => $error === null ? null : $error::class,
        ]);
    }
}
