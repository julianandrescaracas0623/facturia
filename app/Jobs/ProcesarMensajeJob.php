<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\MensajeEntrante;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Procesa un mensaje del canal fuera de la solicitud del webhook (RF-11.12).
 * Cifrado en la cola: la carga lleva texto del usuario. En fallo no se envía
 * al usuario ningún detalle del error.
 */
final class ProcesarMensajeJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly MensajeEntrante $mensaje) {}

    public function handle(ProcesarMensajeEntrante $procesar): void
    {
        $procesar($this->mensaje);
    }
}
