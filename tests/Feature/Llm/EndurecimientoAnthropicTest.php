<?php

use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\ModeloNoDisponible;
use App\Application\Canal\Respondedor;
use App\Infrastructure\Llm\TraductorAnthropic;
use App\Providers\AgenteServiceProvider;
use GuzzleHttp\Psr7\Response;
use Psr\Log\LoggerInterface;
use Tests\Support\AnthropicFake;
use Tests\Support\RegistroEspia;
use Tests\Support\RespuestasAnthropic as R;

/**
 * Endurecimiento del cliente HTTP del adaptador Anthropic (ADR 0010 11.8 bis):
 * red cero en la suite, host fijo, sin redirecciones, Retry-After acotado y
 * lista blanca de cabeceras de salida.
 */

/** Fija una variable de entorno como la leería el SDK ($_ENV y getenv). */
function anthEntorno(string $nombre, ?string $valor): void
{
    if ($valor === null) {
        unset($_ENV[$nombre]);
        putenv($nombre);

        return;
    }
    $_ENV[$nombre] = $valor;
    putenv($nombre.'='.$valor);
}

it('soporte RF-06.9 sin una fábrica de la prueba ninguna solicitud sale a la red', function () {
    $registro = new RegistroEspia;
    app()->instance(LoggerInterface::class, $registro);
    config(['agente.modelo' => 'anthropic']);
    config(['agente.anthropic.api_key' => R::KEY, 'agente.anthropic.max_reintentos' => 0]);
    unset(app()[ModeloLenguaje::class], app()[Respondedor::class]);
    app()->register(AgenteServiceProvider::class, force: true);

    expect(fn () => app(ModeloLenguaje::class)->responder(AnthropicFake::solicitud()))
        ->toThrow(ModeloNoDisponible::class);
    // La fábrica del TestCase base corta antes del transporte real.
    expect($registro->todo())->toContain('LogicException');
});

it('soporte RF-06.9 phpunit.xml deja vacíos AGENTE_MODELO y ANTHROPIC_API_KEY', function () {
    $xml = simplexml_load_file(base_path('phpunit.xml'));
    $env = [];
    foreach ($xml->php->env as $e) {
        $env[(string) $e['name']] = [(string) $e['value'], (string) $e['force']];
    }

    expect($env['AGENTE_MODELO'] ?? null)->toBe(['', 'true'])
        ->and($env['ANTHROPIC_API_KEY'] ?? null)->toBe(['', 'true']);
});

it('soporte RF-06.9 ignora ANTHROPIC_BASE_URL y no sigue redirecciones en Guzzle', function () {
    anthEntorno('ANTHROPIC_BASE_URL', 'https://otro-host.invalid');
    try {
        $f = AnthropicFake::crear([R::fin()]);
        $f->modelo()->responder(AnthropicFake::solicitud());
    } finally {
        anthEntorno('ANTHROPIC_BASE_URL', null);
    }

    $uri = $f->historial[0]['request']->getUri();
    expect($uri->getScheme())->toBe('https')
        ->and($uri->getHost())->toBe('api.anthropic.com')
        ->and($f->opciones[0]['allow_redirects'])->toBeFalse();
});

it('soporte RF-06.9 no sigue redirecciones 3xx del proveedor', function (int $estado) {
    $f = AnthropicFake::crear([
        new Response($estado, ['Location' => 'https://otro-host.invalid/v1/messages']),
        R::fin('no debe leerse'),
    ], ['max_reintentos' => 1]);

    expect(fn () => $f->modelo()->responder(AnthropicFake::solicitud()))->toThrow(ModeloNoDisponible::class)
        ->and($f->solicitudes())->toBe(1)
        ->and($f->mock->count())->toBe(1)
        ->and($f->registro->todo())->not->toContain('otro-host');
})->with([301, 302, 303, 307, 308]);

it('soporte RF-06.12 ignora Retry-After y espera a lo sumo 2 s antes de reintentar', function (array $cabeceras) {
    $limitado = R::error(429);
    foreach ($cabeceras as $nombre => $valor) {
        $limitado = $limitado->withHeader($nombre, $valor);
    }
    $f = AnthropicFake::crear([$limitado, R::fin('Hola.')], ['max_reintentos' => 1]);

    $inicio = microtime(true);
    $r = $f->modelo()->responder(AnthropicFake::solicitud());
    $segundos = microtime(true) - $inicio;

    expect($r->texto())->toBe('Hola.')
        ->and($f->solicitudes())->toBe(2)
        ->and($segundos)->toBeLessThanOrEqual(2.0);
})->with([
    'retry-after' => [['retry-after' => '120']],
    'retry-after-ms' => [['retry-after-ms' => '120000']],
]);

it('soporte RF-06.7 solo envía las cabeceras de la lista blanca', function (bool $fallback) {
    anthEntorno('ANTHROPIC_CUSTOM_HEADERS', "X-Extra: 1\nanthropic-beta: otra-beta");
    try {
        $f = AnthropicFake::crear([R::fin()], ['fallback_servidor' => $fallback]);
        $f->modelo()->responder(AnthropicFake::solicitud());
    } finally {
        anthEntorno('ANTHROPIC_CUSTOM_HEADERS', null);
    }

    $cabeceras = array_change_key_case($f->cabeceras(1));
    expect($cabeceras)->not->toHaveKey('x-extra')
        ->and($cabeceras)->toHaveKey('authorization')
        ->and($cabeceras['authorization'])->toBe(['Bearer '.R::KEY])
        ->and(json_encode($cabeceras))->not->toContain('otra-beta');
    if ($fallback) {
        expect($cabeceras['anthropic-beta'])->toBe([TraductorAnthropic::BETA_FALLBACK]);
    } else {
        expect($cabeceras)->not->toHaveKey('anthropic-beta');
    }
    foreach (array_keys($cabeceras) as $nombre) {
        expect($nombre)->toMatch('/^(authorization|anthropic-version|anthropic-beta|content-type|content-length|accept|user-agent|host|idempotency-key|x-stainless-[a-z-]+)$/');
    }
})->with(['con respaldo' => true, 'sin respaldo' => false]);
