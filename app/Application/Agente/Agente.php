<?php

declare(strict_types=1);

namespace App\Application\Agente;

use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\MensajeModelo;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\ModeloNoDisponible;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\ResultadoHerramienta;
use App\Application\Agente\Modelo\Rol;
use App\Application\Agente\Modelo\SolicitudModelo;
use App\Application\Agente\Privacidad\EnmascaradorDatosPaciente;
use App\Application\Canal\Boton;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respondedor;
use App\Application\Canal\Respuesta;
use App\Application\Canal\TipoMensaje;
use App\Application\SistemaFuente\FuenteNoDisponible;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Agente Radi: bucle de tool-calling sobre `ModeloLenguaje` (ADR 0010).
 *
 * Idempotencia (punto 8): el turno se reclama al final con la restricción
 * única y se marca entregado después del envío. Los logs llevan solo
 * metadatos: nunca texto del usuario, argumentos, resultados ni respuesta.
 */
final readonly class Agente implements Respondedor
{
    public function __construct(
        private ModeloLenguaje $modelo,
        private CatalogoHerramientas $catalogo,
        private PromptSistema $prompt,
        private HistorialConversacion $historial,
        private EnmascaradorDatosPaciente $enmascarador,
        private MensajesAgente $mensajes,
        private LimitesAgente $limites,
        private ClockInterface $reloj,
        private LoggerInterface $logger,
        private Reintentos $reintentos,
    ) {}

    public function responder(MensajeEntrante $mensaje): ?Respuesta
    {
        [$texto, $preguntaReintento] = $this->responderTexto($mensaje);

        if ($texto === null) {
            return null;
        }

        // RF-00.6 / ADR 0011: solo la fuente caída ofrece el botón "Reintentar".
        return $preguntaReintento === null
            ? new Respuesta($texto)
            : $this->conReintento($mensaje, $texto, $preguntaReintento);
    }

    /**
     * Texto a enviar (null = nada) y, si el turno terminó con la fuente no
     * disponible, la pregunta ya filtrada que se ofrece reintentar.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function responderTexto(MensajeEntrante $mensaje): array
    {
        // Voz, foto y documento llegan en T6–T9: texto fijo sin LLM.
        if ($mensaje->tipo !== TipoMensaje::Texto) {
            return [$this->mensajes->medioNoDisponible, null];
        }

        $previo = $this->historial->buscar($mensaje->canal, $mensaje->identidad, $mensaje->idMensaje);
        if ($previo !== null) {
            // RF-06.11: entregado → nada; guardado sin entregar → mismo texto, sin LLM.
            return [$previo->fueEntregado() ? null : $previo->respuesta, null];
        }

        $texto = trim($mensaje->texto ?? '');
        if ($texto === '') {
            return [$this->mensajes->sinRespuesta, null];
        }

        try {
            // RF-16.15: se enmascara antes de construir la solicitud y de guardar.
            $pregunta = $this->enmascarador->enmascarar($texto);
            $turno = $this->ejecutarTurno($mensaje, $pregunta);

            if (! $turno['guardar']) {
                return [$turno['texto'], $turno['motivo'] === 'fuente_no_disponible' ? $pregunta : null];
            }

            $reclamado = $this->historial->registrar(
                $mensaje->canal,
                $mensaje->identidad,
                $mensaje->idMensaje,
                $pregunta,
                $turno['texto'],
                $this->reloj->now(),
            );
        } catch (Throwable $e) {
            // Falla inesperada: se responde y el job no se reintenta (así no se
            // vuelve a llamar al LLM). Solo metadatos: el mensaje de la
            // excepción puede llevar datos del paciente o de la fuente.
            $this->logger->error('Falla inesperada en el turno del agente.', [
                'excepcion' => $e::class,
                'archivo' => basename($e->getFile()),
                'linea' => $e->getLine(),
            ]);

            return [$this->mensajes->sinRespuesta, null];
        }

        // Otra ejecución ganó el reclamo: ella envía su respuesta.
        return [$reclamado ? $turno['texto'] : null, null];
    }

    private function conReintento(MensajeEntrante $mensaje, string $texto, string $pregunta): Respuesta
    {
        try {
            $token = $this->reintentos->ofrecer($mensaje->canal, $mensaje->identidad, $pregunta, $this->reloj->now());

            return new Respuesta($texto, [new Boton('Reintentar', $token)]);
        } catch (Throwable $e) {
            // Sin botón, mismo texto. Solo metadatos (nunca la pregunta ni el token).
            $this->logger->error('No se pudo ofrecer el botón Reintentar.', ['excepcion' => $e::class]);

            return new Respuesta($texto);
        }
    }

    public function marcarEntregada(MensajeEntrante $mensaje): void
    {
        $this->historial->marcarEntregado($mensaje->canal, $mensaje->identidad, $mensaje->idMensaje, $this->reloj->now());
    }

    /**
     * @return array{texto: string, guardar: bool, motivo: string}
     */
    private function ejecutarTurno(MensajeEntrante $mensaje, string $pregunta): array
    {
        $inicio = hrtime(true); // solo para duracion_ms del log
        $inicioReloj = $this->reloj->now(); // RF-06.16: el plazo se mide con el reloj PSR-20
        $sistema = $this->prompt->contenido(); // falla cerrado antes de llamar al LLM
        $definiciones = $this->catalogo->definiciones();
        // RF-06.17: la fecha la pone el motor en el último mensaje (fuera del
        // prompt cacheable y del historial guardado, que lleva solo la pregunta).
        $mensajes = [
            ...$this->historialComoMensajes($mensaje),
            new MensajeModelo(Rol::Usuario, [new BloqueTexto($this->fechaActual($inicioReloj)), new BloqueTexto($pregunta)]),
        ];

        /** @var list<string> $herramientasUsadas */
        $herramientasUsadas = [];
        /** @var list<string> $permitidos */
        $permitidos = [];
        /** @var array<string, ResultadoHerramienta> $ejecutadas resultado por llamada (nombre + argumentos) */
        $ejecutadas = [];
        $consultadoEn = null;
        $iteraciones = 0;

        $cerrar = function (string $texto, bool $guardar, string $motivo) use (&$iteraciones, &$herramientasUsadas, $inicio): array {
            $this->logger->info('Turno del agente terminado.', [
                'desenlace' => $motivo,
                'iteraciones' => $iteraciones,
                'herramientas' => $herramientasUsadas,
                'duracion_ms' => intdiv(hrtime(true) - $inicio, 1_000_000),
            ]);

            return ['texto' => $texto, 'guardar' => $guardar, 'motivo' => $motivo];
        };

        while ($iteraciones < $this->limites->maxIteraciones) {
            if ($this->plazoAgotado($inicioReloj)) {
                return $cerrar($this->mensajes->plazoAgotado, false, 'plazo_agotado');
            }

            $iteraciones++;

            try {
                $respuesta = $this->modelo->responder(new SolicitudModelo($sistema, $mensajes, $definiciones));
            } catch (ModeloNoDisponible) {
                // RF-06.9: sin ejecutar llamadas pendientes ni guardar el turno.
                return $cerrar($this->mensajes->llmNoDisponible, false, 'llm_no_disponible');
            }

            $textoModelo = $respuesta->texto();

            // RN-08 / RF-06.4 / RF-03.4: el texto lo pone el motor, se ignoran las llamadas.
            if (str_contains($textoModelo, Marcadores::FUERA_DE_ALCANCE)) {
                return $cerrar($this->mensajes->fueraDeAlcance, true, 'fuera_de_alcance');
            }
            if (str_contains($textoModelo, Marcadores::CIERRE_CLINICO)) {
                return $cerrar($this->mensajes->cierreClinico, true, 'cierre_clinico');
            }

            $llamadas = $respuesta->llamadas();

            if ($llamadas === []) {
                if ($respuesta->motivo !== MotivoParada::FinTurno || $textoModelo === '') {
                    // Nunca texto truncado ni vacío (RF-06.12).
                    return $cerrar($this->mensajes->sinRespuesta, false, 'sin_respuesta_'.$respuesta->motivo->value);
                }

                // RF-11.7: filtro de salida con los identificadores del turno permitidos.
                $final = $this->enmascarador->enmascarar($textoModelo, $permitidos);
                if ($consultadoEn !== null) {
                    $final .= "\n\n".$this->pieConsulta($consultadoEn); // RF-00.4
                }

                return $cerrar($final, true, 'respuesta');
            }

            // Última vuelta permitida: no tiene sentido ejecutar lo que nadie leerá.
            if ($iteraciones >= $this->limites->maxIteraciones) {
                break;
            }

            // Tope de llamadas distintas por turno (las idénticas se deduplican):
            // si el lote lo excede, se cierra sin ejecutar ninguna de las nuevas.
            $nuevas = [];
            foreach ($llamadas as $llamada) {
                $clave = self::clave($llamada);
                if (! isset($ejecutadas[$clave])) {
                    $nuevas[$clave] = true;
                }
            }
            if (count($ejecutadas) + count($nuevas) > $this->limites->maxLlamadasHerramienta) {
                return $cerrar($this->mensajes->sinRespuesta, false, 'tope_herramientas');
            }

            $resultados = [];
            foreach ($llamadas as $llamada) {
                $clave = self::clave($llamada);
                if (isset($ejecutadas[$clave])) {
                    // Misma consulta en el turno: se reutiliza el resultado con el id de esta llamada.
                    $resultados[] = new ResultadoHerramienta($llamada->id, $ejecutadas[$clave]->contenido, $ejecutadas[$clave]->esError);

                    continue;
                }

                // RF-06.16: sin datos parciales ni turno guardado.
                if ($this->plazoAgotado($inicioReloj)) {
                    return $cerrar($this->mensajes->plazoAgotado, false, 'plazo_agotado');
                }

                try {
                    $resultado = $this->catalogo->ejecutar($llamada);
                } catch (FuenteNoDisponible) {
                    // RF-00.2: se corta el turno sin datos parciales.
                    return $cerrar($this->mensajes->fuenteNoDisponible, false, 'fuente_no_disponible');
                }

                $ejecutadas[$clave] = $resultado;
                $herramientasUsadas[] = $this->catalogo->existe($llamada->nombre) ? $llamada->nombre : 'desconocida';
                if (! $resultado->esError) {
                    $consultadoEn ??= $this->reloj->now();
                    array_push($permitidos, ...self::identificadores($resultado));
                }
                $resultados[] = $resultado;
            }

            // La respuesta del asistente va completa (incluidos bloques opacos).
            $mensajes[] = new MensajeModelo(Rol::Asistente, $respuesta->bloques);
            $mensajes[] = new MensajeModelo(Rol::Usuario, $resultados);
        }

        // RF-06.12: tope alcanzado sin respuesta final.
        return $cerrar($this->mensajes->sinRespuesta, false, 'tope');
    }

    /** @return list<MensajeModelo> */
    private function historialComoMensajes(MensajeEntrante $mensaje): array
    {
        if ($this->limites->intercambiosMax === 0) {
            return [];
        }

        $desde = $this->reloj->now()->modify(sprintf('-%d minutes', $this->limites->vigenciaMin));
        $turnos = $this->historial->recientes($mensaje->canal, $mensaje->identidad, $this->limites->intercambiosMax, $desde);

        $mensajes = [];
        foreach ($turnos as $turno) {
            $mensajes[] = new MensajeModelo(Rol::Usuario, [new BloqueTexto($turno->pregunta)]);
            $mensajes[] = new MensajeModelo(Rol::Asistente, [new BloqueTexto($turno->respuesta)]);
        }

        return $mensajes;
    }

    private function plazoAgotado(DateTimeImmutable $inicio): bool
    {
        $transcurrido = (float) $this->reloj->now()->format('U.u') - (float) $inicio->format('U.u');

        return $transcurrido >= $this->limites->plazoTurnoS;
    }

    private function fechaActual(DateTimeImmutable $ahora): string
    {
        $zona = $this->limites->zonaHoraria;

        return 'Fecha actual: '.$ahora->setTimezone(new DateTimeZone($zona))->format('Y-m-d').' ('.$zona.').';
    }

    private function pieConsulta(DateTimeImmutable $consultadoEn): string
    {
        $local = $consultadoEn->setTimezone(new DateTimeZone($this->limites->zonaHoraria));

        return 'Consultado el '.$local->format('d/m/Y').' a las '.$local->format('H:i').'.';
    }

    /** Identidad de una llamada para deduplicar: nombre + argumentos normalizados. */
    private static function clave(LlamadaHerramienta $llamada): string
    {
        $argumentos = $llamada->argumentos;
        ksort($argumentos);

        return $llamada->nombre."\0".json_encode($argumentos, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Valores de `numero` y `referencia` del resultado: identificadores que el
     * filtro de salida no debe tapar (solo los de este turno).
     *
     * @return list<string>
     */
    private static function identificadores(ResultadoHerramienta $resultado): array
    {
        $datos = json_decode($resultado->contenido, true);
        if (! is_array($datos)) {
            return [];
        }

        $ids = [];
        array_walk_recursive($datos, function (mixed $valor, int|string $clave) use (&$ids): void {
            if (($clave === 'numero' || $clave === 'referencia') && is_string($valor)) {
                $ids[] = $valor;
            }
        });

        return $ids;
    }
}
