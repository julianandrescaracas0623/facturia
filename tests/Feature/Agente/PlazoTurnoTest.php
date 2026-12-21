<?php

use App\Application\Agente\Agente;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Agente\Modelo\SolicitudModelo;
use App\Application\Canal\Respondedor;
use App\Domain\Compartido\Dinero;
use App\Domain\Facturacion\EstadoCuv;
use App\Models\TurnoConversacion;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Tests\Support\EscenarioAgente;
use Tests\Support\Sintetico;

const ARGS_PLAZO = ['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31'];

/** Logger espía; reconstruye el agente para que lo use. */
function plazoEspiarLog(): object
{
    $espia = new class extends AbstractLogger
    {
        public array $registros = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->registros[] = ['mensaje' => (string) $message, 'contexto' => $context];
        }
    };
    app()->instance(LoggerInterface::class, $espia);
    app()->forgetInstance(Agente::class);
    app()->instance(Respondedor::class, app(Agente::class));

    return $espia;
}

function plazoCargar(EscenarioAgente $e): void
{
    $e->fake->conFacturas(Sintetico::factura('FAC-001', null, Dinero::pesos(1_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-05 08:00:00')));
}

/** Modelo que avanza el reloj antes de devolver una llamada a herramienta. */
function plazoModeloLento(MockClock $reloj, int $segundos): ModeloLenguaje
{
    return new class($reloj, $segundos) implements ModeloLenguaje
    {
        public int $llamadas = 0;

        public function __construct(private MockClock $reloj, private int $segundos) {}

        public function responder(SolicitudModelo $solicitud): RespuestaModelo
        {
            $this->llamadas++;
            if ($this->llamadas === 1) {
                $this->reloj->sleep($this->segundos);

                return new RespuestaModelo([new LlamadaHerramienta('l1', 'facturas_emitidas_por_eps', ARGS_PLAZO)], MotivoParada::UsoHerramienta);
            }

            return new RespuestaModelo([new BloqueTexto('respuesta normal')], MotivoParada::FinTurno);
        }
    };
}

function plazoDesenlaces(object $espia): array
{
    return array_values(array_filter(array_column(array_column($espia->registros, 'contexto'), 'desenlace')));
}

it('RF-06.16 termina el turno al alcanzar el plazo sin datos parciales', function (string $caso, int $segundos) {
    $e = EscenarioAgente::crear();
    plazoCargar($e);
    $espia = plazoEspiarLog();

    if ($caso === 'herramienta') {
        // La lectura de la fuente tarda: al volver, el plazo ya se alcanzó.
        $e->fuente->alLeer = fn () => $e->reloj->sleep($segundos);
        $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', ARGS_PLAZO)->responderTexto('no debería llegar');
    } else {
        // El LLM tarda: al volver con un tool_use, la herramienta no debe ejecutarse.
        $lento = plazoModeloLento($e->reloj, $segundos);
        app()->instance(ModeloLenguaje::class, $lento);
        app()->forgetInstance(Agente::class);
        app()->instance(Respondedor::class, app(Agente::class));
    }

    $e->enviar('facturas de diciembre');

    expect($e->textosEnviados())->toBe([config('agente.mensajes.plazo_agotado')]) // sin pie de hora ni datos
        ->and(TurnoConversacion::count())->toBe(0)
        ->and(plazoDesenlaces($espia))->toBe(['plazo_agotado']);

    if ($caso === 'herramienta') {
        expect($e->modelo->solicitudes())->toHaveCount(1) // no hubo 2.ª llamada al LLM
            ->and($e->fuente->lecturas)->toBe(1);
    } else {
        expect($e->fuente->lecturas)->toBe(0) // la herramienta no se ejecutó
            ->and($lento->llamadas)->toBe(1);
    }
})->with([
    'herramienta lenta, 211 s' => ['herramienta', 211],
    'herramienta lenta, justo 210 s' => ['herramienta', 210],
    'LLM lento, 210 s' => ['llm', 210],
    'LLM lento, 211 s' => ['llm', 211],
]);

it('RF-06.16 con 209 s el turno sigue normal', function (string $caso) {
    $e = EscenarioAgente::crear();
    plazoCargar($e);

    if ($caso === 'herramienta') {
        $e->fuente->alLeer = fn () => $e->reloj->sleep(209);
        $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', ARGS_PLAZO)->responderTexto('respuesta normal');
    } else {
        app()->instance(ModeloLenguaje::class, plazoModeloLento($e->reloj, 209));
        app()->forgetInstance(Agente::class);
        app()->instance(Respondedor::class, app(Agente::class));
    }

    $e->enviar('facturas de diciembre');

    expect($e->ultimoEnviado())->toContain('respuesta normal')->toContain('Consultado el')
        ->and($e->fuente->lecturas)->toBe(1)
        ->and(TurnoConversacion::count())->toBe(1);
})->with(['herramienta', 'llm']);
