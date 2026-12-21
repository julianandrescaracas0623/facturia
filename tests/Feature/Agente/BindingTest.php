<?php

use App\Application\Agente\Marcadores;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\PromptSistema;
use App\Application\Canal\Respondedor;
use App\Application\Canal\RespuestaNoDisponible;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use App\Jobs\ProcesarMensajeJob;
use App\Providers\AgenteServiceProvider;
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

it('RF-06.11 el job tiene timeout de 300 s y la cola reintenta después', function () {
    expect((new ProcesarMensajeJob(EscenarioAgente::mensaje()))->timeout)->toBe(300)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan(300)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan(300);
});
