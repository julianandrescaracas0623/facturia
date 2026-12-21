<?php

declare(strict_types=1);

namespace App\Application\Canal\Actions;

use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respondedor;
use App\Application\Canal\TiposAceptados;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Procesa un mensaje entrante. El orden es obligatorio:
 * (1) lista blanca, (2) anulación de reintentos pendientes, (3) tipos
 * aceptados, (4) respondedor.
 */
final readonly class ProcesarMensajeEntrante
{
    public function __construct(
        private ListaBlanca $listaBlanca,
        private CanalMensajeria $canal,
        private Respondedor $respondedor,
        private LoggerInterface $logger,
        private Reintentos $reintentos,
        private ClockInterface $reloj,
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

        // (2) RF-11.14: solo vale el botón "Reintentar" del último mensaje del chat.
        $this->reintentos->anular($mensaje->canal, $mensaje->identidad, $this->reloj->now());

        // (3) RF-11.9: tipos no aceptados reciben la lista, sin descargar nada.
        if (! TiposAceptados::acepta($mensaje)) {
            $this->canal->enviarTexto($mensaje->identidad, TiposAceptados::AVISO);

            return;
        }

        // (4) Motor de respuesta (envío y marca de entrega, RF-06.11).
        (new EntregarRespuesta($this->canal, $this->respondedor))($mensaje);
    }
}
