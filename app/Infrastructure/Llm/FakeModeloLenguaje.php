<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\ModeloNoDisponible;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Agente\Modelo\SolicitudModelo;
use LogicException;

/**
 * Doble del LLM para local/testing (ADR 0010 punto 1), programable por guion y
 * con grabación de cada solicitud. Guion agotado → LogicException (error de la
 * prueba); con `$respuestaPorDefecto` (solo local) responde "[modelo falso]".
 *
 * `responder()` cumple dos papeles: con una SolicitudModelo es el puerto; con
 * una RespuestaModelo la agrega al guion (y la devuelve).
 */
final class FakeModeloLenguaje implements ModeloLenguaje
{
    public const TEXTO_POR_DEFECTO = '[modelo falso]';

    /** @var list<RespuestaModelo|null> null = fallar */
    private array $guion = [];

    /** @var list<SolicitudModelo> */
    private array $solicitudes = [];

    private int $secuencia = 0;

    public function __construct(private readonly bool $respuestaPorDefecto = false) {}

    public function responderTexto(string $texto): self
    {
        $this->guion[] = new RespuestaModelo([new BloqueTexto($texto)], MotivoParada::FinTurno);

        return $this;
    }

    /** @param  array<mixed>  $argumentos */
    public function llamarHerramienta(string $nombre, array $argumentos = []): self
    {
        $id = 'llamada-'.++$this->secuencia;
        $this->guion[] = new RespuestaModelo([new LlamadaHerramienta($id, $nombre, $argumentos)], MotivoParada::UsoHerramienta);

        return $this;
    }

    public function fallar(): self
    {
        $this->guion[] = null;

        return $this;
    }

    public function responder(SolicitudModelo|RespuestaModelo $solicitud): RespuestaModelo
    {
        if ($solicitud instanceof RespuestaModelo) {
            $this->guion[] = $solicitud;

            return $solicitud;
        }

        $this->solicitudes[] = $solicitud;

        if ($this->guion === []) {
            if ($this->respuestaPorDefecto) {
                return new RespuestaModelo([new BloqueTexto(self::TEXTO_POR_DEFECTO)], MotivoParada::FinTurno);
            }

            throw new LogicException('El guion del modelo falso se agotó.');
        }

        $siguiente = array_shift($this->guion);

        return $siguiente ?? throw ModeloNoDisponible::porFallo();
    }

    /** @return list<SolicitudModelo> */
    public function solicitudes(): array
    {
        return $this->solicitudes;
    }
}
