<?php

use App\Application\Agente\Agente;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Agente\Modelo\SolicitudModelo;
use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\Boton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use App\Application\Canal\Respondedor;
use App\Jobs\ProcesarMensajeJob;
use App\Models\TurnoConversacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioAgente;

/** Inserta un intercambio ya guardado (sin pasar por el agente). */
function sembrarTurno(string $pregunta, string $respuesta, int $haceMin, bool $entregado = true, string $canal = 'telegram', string $identidad = EscenarioAgente::IDENTIDAD, ?string $idMensaje = null): TurnoConversacion
{
    static $n = 0;
    $creado = Carbon::parse(EscenarioAgente::AHORA, 'UTC')->subMinutes($haceMin);
    $id = $idMensaje ?? 'seed-'.++$n; // fuera de la arrow fn: esta captura $n por valor

    return TurnoConversacion::unguarded(fn () => TurnoConversacion::create([
        'canal' => $canal,
        'identidad' => $identidad,
        'id_mensaje' => $id,
        'pregunta' => $pregunta,
        'respuesta' => $respuesta,
        'entregada_en' => $entregado ? $creado : null,
        'created_at' => $creado,
        'updated_at' => $creado,
    ]));
}

it('RF-06.10 incluye solo los intercambios vigentes y entregados de la misma identidad', function () {
    $e = EscenarioAgente::crear();
    foreach (range(1, 7) as $i) { // q1x es el más antiguo (17 min), q7x el más reciente (5 min)
        sembrarTurno("q{$i}x", "r{$i}x", 18 - $i);
    }
    sembrarTurno('vencida', 'rvencida', 61);
    sembrarTurno('sinentregar', 'rsinentregar', 2, entregado: false);
    sembrarTurno('otraidentidad', 'rotraidentidad', 3, identidad: '900002');
    sembrarTurno('otrocanal', 'rotrocanal', 3, canal: 'whatsapp');
    $e->modelo->responderTexto('ok');

    $e->enviar('pregunta actual');

    $textos = EscenarioAgente::textosDe($e->modelo->solicitudes()[0]);
    $planos = array_map(fn ($t) => $t[1], $textos);
    // RF-06.17 (T4a): el último mensaje lleva primero la fecha actual que pone el motor.
    expect($planos)->toBe(['q3x', 'r3x', 'q4x', 'r4x', 'q5x', 'r5x', 'q6x', 'r6x', 'q7x', 'r7x', 'Fecha actual: 2026-12-20 (America/Bogota).', 'pregunta actual'])
        ->and(count($e->modelo->solicitudes()[0]->mensajes))->toBe(11);
    // Solo texto: ningún bloque de herramienta en el historial.
    foreach (array_slice($e->modelo->solicitudes()[0]->mensajes, 0, 10) as $m) {
        expect($m->bloques)->toHaveCount(1)->and($m->bloques[0])->toBeInstanceOf(BloqueTexto::class);
    }
});

it('RF-06.11 no vuelve a llamar al LLM ante un reintento del mismo mensaje', function (string $caso) {
    $e = EscenarioAgente::crear();
    $mensaje = EscenarioAgente::mensaje('hola', 'MSG-7');

    if ($caso === 'entregado') {
        sembrarTurno('hola', 'respuesta previa', 1, idMensaje: 'MSG-7');
        $e->modelo->responderTexto('no debe usarse');
        $e->procesar($mensaje);
        expect($e->modelo->solicitudes())->toBe([])->and($e->canal->enviados())->toBe([]);

        return;
    }

    if ($caso === 'guardado sin entregar') {
        // 1.er intento: el canal falla al enviar; 2.º intento (reintento del job): reenvía lo guardado.
        $e->modelo->responderTexto('respuesta única');
        $falla = new class($e->canal) implements CanalMensajeria
        {
            public int $intentos = 0;

            public function __construct(private $real) {}

            public function canal(): Canal
            {
                return Canal::Telegram;
            }

            public function enviarTexto(string $identidad, string $texto): void
            {
                if (++$this->intentos === 1) {
                    throw new RuntimeException('Telegram caído');
                }
                $this->real->enviarTexto($identidad, $texto);
            }

            public function enviarTextoConBotones(string $identidad, string $texto, Boton ...$botones): void
            {
                $this->real->enviarTextoConBotones($identidad, $texto, ...$botones);
            }

            public function acusarPulsacion(PulsacionBoton $pulsacion): void {}

            public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void {}
        };
        app()->instance(CanalMensajeria::class, $falla);

        $job = new ProcesarMensajeJob($mensaje);
        expect(fn () => $job->handle(app(ProcesarMensajeEntrante::class)))->toThrow(RuntimeException::class);
        $job->handle(app(ProcesarMensajeEntrante::class));

        expect($e->modelo->solicitudes())->toHaveCount(1)
            ->and($e->textosEnviados())->toBe(['respuesta única'])
            ->and(TurnoConversacion::first()->entregada_en)->not->toBeNull();

        return;
    }

    // 'choque de restricción única': otra ejecución guarda el mismo turno mientras este llama al LLM.
    app()->instance(ModeloLenguaje::class, new class implements ModeloLenguaje
    {
        public function responder(SolicitudModelo $solicitud): RespuestaModelo
        {
            sembrarTurno('hola', 'ganó la otra ejecución', 0, idMensaje: 'MSG-7');

            return new RespuestaModelo([new BloqueTexto('respuesta perdedora')], MotivoParada::FinTurno);
        }
    });
    app()->forgetInstance(Agente::class);
    app()->instance(Respondedor::class, app(Agente::class));

    $e->procesar($mensaje);

    expect($e->canal->enviados())->toBe([])->and(TurnoConversacion::count())->toBe(1);
})->with(['entregado', 'guardado sin entregar', 'choque de restricción única']);

it('RF-06.13 guarda el historial cifrado en reposo', function () {
    $e = EscenarioAgente::crear();
    $e->modelo->responderTexto('respuesta reservada del asistente');

    $e->enviar('pregunta reservada del usuario');

    $crudo = json_encode(DB::table('turnos_conversacion')->get()->all());
    expect($crudo)->not->toContain('pregunta reservada del usuario')->not->toContain('respuesta reservada del asistente');
    $turno = TurnoConversacion::first();
    expect($turno->pregunta)->toBe('pregunta reservada del usuario')
        ->and($turno->respuesta)->toContain('respuesta reservada del asistente');
});

it('RF-06.14 elimina los intercambios vencidos', function () {
    EscenarioAgente::crear();
    sembrarTurno('vieja', 'r', 61);
    sembrarTurno('vieja2', 'r', 600);
    sembrarTurno('vigente', 'r', 59);

    Artisan::call('model:prune', ['--model' => TurnoConversacion::class]);

    expect(TurnoConversacion::count())->toBe(1)
        ->and(TurnoConversacion::first()->pregunta)->toBe('vigente');
});
