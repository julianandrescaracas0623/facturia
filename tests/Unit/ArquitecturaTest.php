<?php

use App\Application\Actions\ListarPendientesFacturar;
use App\Application\Agente\Agente;
use App\Application\Agente\Herramientas\FacturasEmitidasPorEps;
use App\Application\Agente\Herramientas\Herramienta;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\Actions\ProcesarPulsacionBoton;
use App\Application\Canal\Boton;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respuesta;
use App\Domain\Compartido\Dinero;
use App\Domain\Compartido\MotivoRangoInvalido;
use App\Domain\Compartido\RangoFechas;
use App\Infrastructure\Canal\CanalEnMemoria;
use App\Infrastructure\Canal\EloquentReintentos;
use App\Infrastructure\Canal\Telegram\CanalTelegram;
use App\Infrastructure\Llm\ClienteAnthropicFactory;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use App\Infrastructure\Llm\ModeloLenguajeAnthropic;
use App\Infrastructure\Llm\ParametrosAnthropic;
use App\Infrastructure\Llm\TraductorAnthropic;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use App\Jobs\ProcesarPulsacionJob;
use App\Providers\AgenteServiceProvider;
use App\Providers\CanalServiceProvider;
use App\Providers\SistemaFuenteServiceProvider;

// Guarda: una regla arch sobre un namespace vacío pasa "por vacía".
// Esta prueba obliga a que las capas existan para que las reglas signifiquen algo.
it('las capas Domain, Application e Infrastructure existen (las reglas arch no son vacías)', function () {
    expect(class_exists(Dinero::class))->toBeTrue()
        ->and(class_exists(ListarPendientesFacturar::class))->toBeTrue()
        ->and(class_exists(FakeSistemaFuente::class))->toBeTrue();
});

arch('RF-00.1 Application no depende de Infrastructure')
    ->expect('App\Application')
    ->not->toUse('App\Infrastructure');

arch('el dominio no depende de Laravel ni de capas externas')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'App\Application', 'App\Infrastructure']);

arch('Actions no dependen de Illuminate')
    ->expect('App\Application\Actions')
    ->not->toUse('Illuminate');

// BAJO-1: el Fake solo puede cablearse desde el provider (que lo restringe a local/testing).
arch('el Fake solo se usa en el provider de SistemaFuente')
    ->expect(FakeSistemaFuente::class)
    ->toOnlyBeUsedIn([SistemaFuenteServiceProvider::class]);

// Guarda propia del canal (no se mezcla con la guarda anterior para no romperla antes de T1).
it('RF-17.1 las clases del canal existen (las reglas arch del canal no son vacías)', function () {
    expect(interface_exists(CanalMensajeria::class))->toBeTrue()
        ->and(class_exists(ProcesarMensajeEntrante::class))->toBeTrue()
        ->and(class_exists(CanalTelegram::class))->toBeTrue()
        ->and(class_exists(CanalEnMemoria::class))->toBeTrue()
        ->and(class_exists(CanalServiceProvider::class))->toBeTrue();
});

arch('RF-17.1 Application y Domain no dependen de adaptadores de canal')
    ->expect(['App\Application', 'App\Domain'])
    ->not->toUse('App\Infrastructure\Canal');

arch('RF-17.1 el puerto del canal en Application no usa Illuminate')
    ->expect('App\Application\Canal')
    ->not->toUse('Illuminate');

arch('RF-17.7 CanalEnMemoria solo se usa en el provider del canal')
    ->expect(CanalEnMemoria::class)
    ->toOnlyBeUsedIn([CanalServiceProvider::class]);

// Guarda propia del motor del agente (T2): sin ella, las reglas pasarían por vacías.
it('RF-06.5 las clases del agente existen (las reglas arch del agente no son vacías)', function () {
    expect(class_exists(Agente::class))->toBeTrue()
        ->and(interface_exists(ModeloLenguaje::class))->toBeTrue()
        ->and(interface_exists(Herramienta::class))->toBeTrue()
        ->and(class_exists(FakeModeloLenguaje::class))->toBeTrue()
        ->and(class_exists(AgenteServiceProvider::class))->toBeTrue();
});

arch('RF-06.5 Application\Agente no depende de Laravel, Infrastructure ni SDK')
    ->expect('App\Application\Agente')
    ->not->toUse(['Illuminate', 'App\Infrastructure', 'Anthropic']);

arch('RF-06.5 las herramientas solo se usan dentro del agente y su provider')
    ->expect(Herramienta::class)
    ->toOnlyBeUsedIn(['App\Application\Agente', AgenteServiceProvider::class]);

arch('RF-06.5 el modelo falso solo se usa en el provider del agente')
    ->expect(FakeModeloLenguaje::class)
    ->toOnlyBeUsedIn([AgenteServiceProvider::class]);

// Guarda propia del adaptador Anthropic (T3): sin ella, las reglas pasarían por vacías.
it('RF-06.5 las clases del adaptador Anthropic existen (las reglas arch no son vacías)', function () {
    expect(class_exists(ModeloLenguajeAnthropic::class))->toBeTrue()
        ->and(class_exists(TraductorAnthropic::class))->toBeTrue()
        ->and(class_exists(ParametrosAnthropic::class))->toBeTrue()
        ->and(class_exists(ClienteAnthropicFactory::class))->toBeTrue();
});

arch('RF-06.5 solo Infrastructure\\Llm usa el SDK de Anthropic y Guzzle')
    ->expect('App')
    ->not->toUse(['Anthropic', 'GuzzleHttp'])
    ->ignoring('App\\Infrastructure\\Llm');

arch('RF-06.5 Application y Domain no usan el SDK de Anthropic ni Guzzle')
    ->expect(['App\\Application', 'App\\Domain'])
    ->not->toUse(['Anthropic', 'GuzzleHttp']);

// Guarda de T4a: sin ella, las reglas arch del dominio pasarían por vacías para estas clases.
it('RF-00.1 las clases de RF-02 existen (las reglas arch no son vacías)', function () {
    expect(class_exists(RangoFechas::class))->toBeTrue()
        ->and(enum_exists(MotivoRangoInvalido::class))->toBeTrue()
        ->and(class_exists(FacturasEmitidasPorEps::class))->toBeTrue();
});

arch('RF-00.1 el dominio de rangos no depende de Laravel')
    ->expect([RangoFechas::class, MotivoRangoInvalido::class])
    ->not->toUse(['Illuminate', 'App\\Application', 'App\\Infrastructure']);

arch('RF-02.1 la herramienta de facturas emitidas solo se usa en el agente y su provider')
    ->expect(FacturasEmitidasPorEps::class)
    ->toOnlyBeUsedIn(['App\\Application\\Agente', AgenteServiceProvider::class]);

// Guarda de T4b: sin ella, las reglas arch del botón pasarían por vacías.
it('RF-17.1 las clases del botón y del reintento existen (las reglas arch no son vacías)', function () {
    expect(class_exists(Boton::class))->toBeTrue()
        ->and(class_exists(Respuesta::class))->toBeTrue()
        ->and(class_exists(PulsacionBoton::class))->toBeTrue()
        ->and(interface_exists(Reintentos::class))->toBeTrue()
        ->and(class_exists(ProcesarPulsacionBoton::class))->toBeTrue()
        ->and(class_exists(EloquentReintentos::class))->toBeTrue()
        ->and(class_exists(ProcesarPulsacionJob::class))->toBeTrue();
});

arch('RF-17.1 los DTO del botón y el puerto de reintentos no dependen de Laravel ni de Infrastructure')
    ->expect([Boton::class, Respuesta::class, PulsacionBoton::class, Reintentos::class, ProcesarPulsacionBoton::class])
    ->not->toUse(['Illuminate', 'App\\Infrastructure', 'App\\Models']);

arch('RF-11.14 EloquentReintentos solo se usa en el provider del canal')
    ->expect(EloquentReintentos::class)
    ->toOnlyBeUsedIn([CanalServiceProvider::class]);

it('RF-17.1 App\\Application\\Canal no menciona callback', function () {
    $archivos = glob(dirname(__DIR__, 2).'/app/Application/Canal/{,Actions/}*.php', GLOB_BRACE);

    expect($archivos)->not->toBeEmpty();
    foreach ($archivos as $archivo) {
        expect(stripos(file_get_contents($archivo), 'callback'))->toBeFalse(basename($archivo));
    }
});
