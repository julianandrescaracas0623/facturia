<?php

use App\Application\Agente\Agente;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\Marcadores;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\PromptSistema;
use App\Application\Canal\Respondedor;
use App\Application\Canal\RespuestaNoDisponible;
use App\Infrastructure\Llm\ClienteAnthropicFactory;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use App\Infrastructure\Llm\ModeloLenguajeAnthropic;
use App\Jobs\ProcesarMensajeJob;
use App\Providers\AgenteServiceProvider;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Illuminate\Contracts\Container\BindingResolutionException;
use Tests\Support\EscenarioAgente;

/** Simula el entorno/config: olvida lo ligado y vuelve a registrar el provider. */
function religarAgente(?string $modelo, ?string $entorno = null): void
{
    config(['agente.modelo' => $modelo]);
    if ($entorno !== null) {
        app()['env'] = $entorno;
    }
    unset(app()[ModeloLenguaje::class], app()[Respondedor::class]);
    app()->register(AgenteServiceProvider::class, force: true);
}

it('RF-06.9 responde Radi no disponible si no hay modelo configurado', function (?string $modelo, ?string $entorno) {
    religarAgente($modelo, $entorno);

    expect(fn () => app(ModeloLenguaje::class))->toThrow(BindingResolutionException::class)
        ->and(app(Respondedor::class))->toBeInstanceOf(RespuestaNoDisponible::class);
})->with([
    'null' => [null, null],
    'vacío' => ['', null],
    'otro' => ['otro', null],
    'fake en production' => ['fake', 'production'],
    'fake en staging' => ['fake', 'staging'],
    'fake en LOCAL (mayúsculas)' => ['fake', 'LOCAL'],
]);

it('RF-06.9 liga el modelo falso en testing cuando la configuración lo pide', function () {
    religarAgente('fake', 'testing');

    expect(app(ModeloLenguaje::class))->toBeInstanceOf(FakeModeloLenguaje::class)
        ->and(app(Respondedor::class))->not->toBeInstanceOf(RespuestaNoDisponible::class);
});

it('RF-06.6 no resuelve un prompt de versión inválida ni inexistente (falla cerrado)', function (string $version) {
    config(['agente.prompt_version' => $version]);
    unset(app()[PromptSistema::class]);

    expect(fn () => app(PromptSistema::class)->contenido())->toThrow(RuntimeException::class);
})->with(['recorrido de ruta' => ['../../.env'], 'inexistente' => ['v999'], 'vacía' => ['']]);

it('RF-06.6 el prompt v1 contiene ambos marcadores', function () {
    $prompt = file_get_contents(resource_path('prompts/radi/sistema-v1.md'));

    expect($prompt)->toContain(Marcadores::FUERA_DE_ALCANCE)->toContain(Marcadores::CIERRE_CLINICO);
});

it('RF-06.6 el prompt v2 es el vigente y conserva marcadores y la cláusula de dato-no-instrucción', function () {
    $prompt = file_get_contents(resource_path('prompts/radi/sistema-v2.md'));

    expect(config('agente.prompt_version'))->toBe('v2')
        ->and(trim($prompt))->not->toBe('')
        ->and($prompt)->toContain(Marcadores::FUERA_DE_ALCANCE)->toContain(Marcadores::CIERRE_CLINICO)
        ->and(mb_strtolower($prompt))->toMatch('/dato.{0,60}no.{0,30}instrucci/su')
        ->and($prompt)->toContain('Fecha actual')
        ->and(app(PromptSistema::class)->contenido())->toBe(trim($prompt));
});

it('RF-06.16 el plazo del turno es 210 s y debe ser positivo', function () {
    expect(config('agente.plazo_turno_s'))->toBe(210)
        ->and(app(LimitesAgente::class)->plazoTurnoS)->toBe(210)
        ->and(config('agente.mensajes.plazo_agotado'))->toBeString()->not->toBe('');

    config(['agente.plazo_turno_s' => 0]);
    expect(fn () => app(LimitesAgente::class))->toThrow(InvalidArgumentException::class);
});

it('RF-06.11 el job tiene timeout de 300 s y la cola reintenta después', function () {
    expect((new ProcesarMensajeJob(EscenarioAgente::mensaje()))->timeout)->toBe(300)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan(300)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan(300);
});

/** Liga el adaptador Anthropic con un cliente sin red (cola vacía: cualquier solicitud lanza). */
function religarAnthropic(?string $key, string $entorno, array &$historial): void
{
    $mock = new MockHandler;
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($historial));
    app()->instance(ClienteAnthropicFactory::class, new ClienteAnthropicFactory($stack));
    config(['agente.anthropic.api_key' => $key]);
    religarAgente('anthropic', $entorno);
}

it('RF-06.9 responde Radi no disponible si falta la API key de Anthropic', function (?string $key, string $entorno) {
    $historial = [];

    // Control: con key válida el mismo entorno sí liga el adaptador.
    religarAnthropic('sk-ant-prueba-NO-REAL', $entorno, $historial);
    expect(app(ModeloLenguaje::class))->toBeInstanceOf(ModeloLenguajeAnthropic::class);

    religarAnthropic($key, $entorno, $historial);
    expect(fn () => app(ModeloLenguaje::class))->toThrow(BindingResolutionException::class)
        ->and(app(Respondedor::class))->toBeInstanceOf(RespuestaNoDisponible::class)
        ->and($historial)->toBe([]);
})->with([
    'null en testing' => [null, 'testing'],
    'vacía en testing' => ['', 'testing'],
    'espacios en testing' => ['   ', 'testing'],
    'null en production' => [null, 'production'],
    'vacía en production' => ['', 'production'],
    'espacios en production' => ['   ', 'production'],
]);

it('RF-06.9 liga el adaptador Anthropic y el agente con key, también en production, sin llamar al proveedor', function (string $entorno) {
    $historial = [];
    religarAnthropic('sk-ant-prueba-NO-REAL', $entorno, $historial);

    expect(app(ModeloLenguaje::class))->toBeInstanceOf(ModeloLenguajeAnthropic::class)
        ->and(app(Respondedor::class))->toBeInstanceOf(Agente::class)
        ->and($historial)->toBe([]);
})->with(['testing', 'production']);
