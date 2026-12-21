<?php

declare(strict_types=1);

namespace App\Application\Canal\Actions;

use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Respondedor;
use App\Application\Canal\TiposAceptados;
use Psr\Log\LoggerInterface;

/**
 * Procesa un mensaje entrante. El orden es obligatorio:
 * (1) lista blanca, (2) tipos aceptados, (3) respondedor.
 */
final readonly class ProcesarMensajeEntrante
{
    public function __construct(
        private ListaBlanca $listaBlanca,
        private CanalMensajeria $canal,
        private Respondedor $respondedor,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(MensajeEntrante $mensaje): void
    {
        // (1) RF-11.2 / RF-17.5: extraños en silencio; el log no lleva contenido
        // (la hora la pone el propio registro del log).
        if ($this->listaBlanca->usuarioAutorizado($mensaje->canal, $mensaje->identidad) === null) {
            $this->logger->warning('Mensaje de identidad no autorizada descartado.', [
                'canal' => $mensaje->canal->value,
                'identidad' => $mensaje->identidad,
                'tipo' => $mensaje->tipo->value,
            ]);

            return;
        }

        // (2) RF-11.9: tipos no aceptados reciben la lista, sin descargar nada.
        if (! TiposAceptados::acepta($mensaje)) {
            $this->canal->enviarTexto($mensaje->identidad, TiposAceptados::AVISO);

            return;
        }

        // (3) Motor de respuesta. null = nada que enviar (ya entregado o
        // reclamado por otra ejecución, RF-06.11). La entrega se marca solo
        // después de enviar con éxito: si el envío falla, el reintento reenvía.
        $respuesta = $this->respondedor->responder($mensaje);
        if ($respuesta === null) {
            return;
        }

        $this->canal->enviarTexto($mensaje->identidad, $respuesta);
        $this->respondedor->marcarEntregada($mensaje);
    }
}
