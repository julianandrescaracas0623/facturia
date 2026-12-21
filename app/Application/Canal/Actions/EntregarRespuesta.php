<?php

declare(strict_types=1);

namespace App\Application\Canal\Actions;

use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Respondedor;

/**
 * Pide la respuesta al motor, la envía (con botones si los trae) y marca la
 * entrega solo después de enviar con éxito: si el envío falla, el reintento
 * del job reenvía (RF-06.11). null = nada que enviar.
 */
final readonly class EntregarRespuesta
{
    public function __construct(
        private CanalMensajeria $canal,
        private Respondedor $respondedor,
    ) {}

    public function __invoke(MensajeEntrante $mensaje): void
    {
        $respuesta = $this->respondedor->responder($mensaje);
        if ($respuesta === null) {
            return;
        }

        if ($respuesta->tieneBotones()) {
            $this->canal->enviarTextoConBotones($mensaje->identidad, $respuesta->texto, ...$respuesta->botones);
        } else {
            $this->canal->enviarTexto($mensaje->identidad, $respuesta->texto);
        }

        $this->respondedor->marcarEntregada($mensaje);
    }
}
