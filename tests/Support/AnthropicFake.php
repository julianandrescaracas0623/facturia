<?php

namespace Tests\Support;

use App\Application\Agente\Agente;
use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\MensajeModelo;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\Rol;
use App\Application\Agente\Modelo\SolicitudModelo;
use App\Application\Canal\Respondedor;
use App\Infrastructure\Llm\ClienteAnthropicFactory;
use App\Providers\AgenteServiceProvider;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Log\LoggerInterface;

/**
 * Cableado de pruebas del adaptador Anthropic sin red: `ClienteAnthropicFactory`
 * con un HandlerStack sobre MockHandler (cola de respuestas/excepciones) y
 * Middleware::history (cada solicitud real que sale del SDK). Un MockHandler
 * sin respuestas lanza excepción: ninguna prueba puede salir a la red.
 */
final class AnthropicFake
{
    public MockHandler $mock;

    /** @var array<int, array<string, mixed>> */
    public array $historial = [];

    public RegistroEspia $registro;

    public ClienteAnthropicFactory $fabrica;

    /** @var list<array<string, mixed>> opciones Guzzle vistas por el handler en cada solicitud */
    public array $opciones = [];

    /**
     * @param  list<mixed>  $respuestas  Response | Throwable | callable
     * @param  array<string, mixed>  $config  sobreescribe agente.anthropic.*
     */
    public static function crear(array $respuestas = [], array $config = [], ?string $entorno = 'testing'): self
    {
        $f = new self;
        $f->registro = new RegistroEspia;
        $f->mock = new MockHandler;
        foreach ($respuestas as $r) {
            $f->mock->append($r);
        }
        // Registra las opciones Guzzle (timeout, connect_timeout) de cada intento.
        $stack = HandlerStack::create($f->mock);
        $stack->push(function (callable $handler) use ($f) {
            return function ($request, array $options) use ($handler, $f) {
                $f->opciones[] = $options;

                return $handler($request, $options);
            };
        });
        $stack->push(Middleware::history($f->historial));

        $f->fabrica = new ClienteAnthropicFactory($stack);

        config(['agente.modelo' => 'anthropic']);
        config(['agente.anthropic' => array_merge([
            'api_key' => RespuestasAnthropic::KEY,
            'modelo' => 'claude-opus-5-5',
            'esfuerzo' => 'low',
            'max_tokens' => 16000,
            'timeout_s' => 25,
            'connect_timeout_s' => 5,
            'max_reintentos' => 0,
            'fallback_servidor' => true,
        ], $config)]);

        if ($entorno !== null) {
            app()['env'] = $entorno;
        }
        app()->instance(ClienteAnthropicFactory::class, $f->fabrica);
        app()->instance(LoggerInterface::class, $f->registro);
        app()->instance('log', $f->registro);

        $f->religar();

        return $f;
    }

    /** Olvida lo ligado y vuelve a registrar el provider (como BindingTest). */
    public function religar(): void
    {
        unset(app()[ModeloLenguaje::class], app()[Respondedor::class]);
        app()->register(AgenteServiceProvider::class, force: true);
    }

    public function modelo(): ModeloLenguaje
    {
        return app(ModeloLenguaje::class);
    }

    /** Agente real (con su catálogo, historial y prompt) sobre el adaptador Anthropic. */
    public function agenteReal(): EscenarioAgente
    {
        $e = EscenarioAgente::crear();
        $this->religar();
        app()->instance(ModeloLenguaje::class, $this->modelo());
        app()->forgetInstance(Agente::class);
        app()->instance(Respondedor::class, app(Agente::class));

        return $e;
    }

    /** Solicitud mínima para llamar al adaptador sin el motor. */
    public static function solicitud(string $texto = 'texto-secreto-usuario'): SolicitudModelo
    {
        return new SolicitudModelo(
            'Prompt de sistema de prueba.',
            [new MensajeModelo(Rol::Usuario, [new BloqueTexto($texto)])],
            app(CatalogoHerramientas::class)->definiciones(),
        );
    }

    public function solicitudes(): int
    {
        return count($this->historial);
    }

    /** Cuerpo JSON decodificado de la solicitud n (1 = primera). */
    public function cuerpo(int $n, bool $asociativo = true): mixed
    {
        return json_decode((string) $this->historial[$n - 1]['request']->getBody(), $asociativo, flags: JSON_THROW_ON_ERROR);
    }

    public function cuerpoCrudo(int $n): string
    {
        return (string) $this->historial[$n - 1]['request']->getBody();
    }

    /** @return array<string, list<string>> */
    public function cabeceras(int $n): array
    {
        return $this->historial[$n - 1]['request']->getHeaders();
    }
}
