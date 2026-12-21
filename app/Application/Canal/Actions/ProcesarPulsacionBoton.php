<?php

declare(strict_types=1);

namespace App\Application\Canal\Actions;

use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respondedor;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Procesa la pulsación de un botón "Reintentar" (RF-11.13–.15, ADR 0011).
 * Orden obligatorio: (1) lista blanca, (2) acuse, (3) consumo del token,
 * (4) reproceso de la pregunta guardada o texto fijo de botón no vigente.
 * El token nunca se registra ni llega al LLM.
 */
final readonly class ProcesarPulsacionBoton
{
    public function __construct(
        private ListaBlanca $listaBlanca,
        private CanalMensajeria $canal,
        private Respondedor $respondedor,
        private Reintentos $reintentos,
        private ClockInterface $reloj,
        private LoggerInterface $logger,
        private string $botonVencido,
    ) {}

    public function __invoke(PulsacionBoton $pulsacion): void
    {
        // (1) RF-11.2 / RF-17.5: extraños en silencio, sin acuse ni consumo.
        if ($this->listaBlanca->usuarioAutorizado($pulsacion->canal, $pulsacion->identidad) === null) {
            $this->logger->warning('Pulsación de identidad no autorizada descartada.', [
                'canal' => $pulsacion->canal->value,
                'identidad' => $pulsacion->identidad,
            ]);

            return;
        }

        // (2) El acuse solo quita el indicador de espera: si falla, se sigue.
        try {
            $this->canal->acusarPulsacion($pulsacion);
        } catch (Throwable $e) {
            $this->logger->warning('No se pudo acusar una pulsación de botón.', [
                'canal' => $pulsacion->canal->value,
                'error' => $e::class,
            ]);
        }

        // (3) RF-11.14 / RF-11.15: usado, vencido, reemplazado u otro par → texto fijo.
        $mensaje = $this->reintentos->consumir($pulsacion, $this->reloj->now());
        if ($mensaje === null) {
            $this->canal->enviarTexto($pulsacion->identidad, $this->botonVencido);

            return;
        }

        // (4) RF-11.13: solo la pregunta guardada, con la idempotencia de RF-06.11.
        (new EntregarRespuesta($this->canal, $this->respondedor))($mensaje);
    }
}
