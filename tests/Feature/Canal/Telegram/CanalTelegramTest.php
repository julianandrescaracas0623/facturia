<?php

use App\Application\Canal\Boton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\CanalNoDisponible;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const TOKEN_PRUEBA = '123456:TOKEN-FALSO-PARA-PRUEBAS';

beforeEach(function () {
    config([
        'canal.mensajeria' => 'telegram',
        'canal.telegram.token' => TOKEN_PRUEBA,
    ]);
});

function canalTelegram(): CanalMensajeria
{
    return app(CanalMensajeria::class);
}

it('contrato: enviarTexto llama sendMessage con el chat_id correcto', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

    canalTelegram()->enviarTexto('900001', 'hola');

    Http::assertSent(fn ($r) => str_contains($r->url(), '/sendMessage')
        && (string) $r['chat_id'] === '900001'
        && $r['text'] === 'hola');
});

it('contrato: descargar obtiene el archivo con getFile y lo guarda en la ruta destino', function () {
    Http::fake([
        'api.telegram.org/bot*/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'documents/f1.pdf']]),
        'api.telegram.org/file/*' => Http::response('contenido-de-prueba'),
    ]);
    $ruta = sys_get_temp_dir().'/facturia-prueba-'.bin2hex(random_bytes(4));

    canalTelegram()->descargar(new ReferenciaArchivo('DOC-FILE-1'), $ruta);

    expect(file_get_contents($ruta))->toBe('contenido-de-prueba');
    @unlink($ruta);
});

it('RF-11.10 no registra la URL de descarga ni el token', function (string $escenario) {
    $registros = [];
    Log::listen(function ($evento) use (&$registros) {
        $registros[] = $evento->message.' '.json_encode($evento->context);
    });

    $url = 'https://api.telegram.org/bot'.TOKEN_PRUEBA.'/getFile';
    Http::fake(match ($escenario) {
        'éxito' => [
            'api.telegram.org/bot*/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'documents/f1.pdf']]),
            'api.telegram.org/file/*' => Http::response('x'),
        ],
        'http 500' => ['*' => Http::response('error', 500)],
        'conexión' => fn () => throw new ConnectionException("cURL error 6: Could not resolve host for {$url}"),
    });
    $ruta = sys_get_temp_dir().'/facturia-prueba-'.bin2hex(random_bytes(4));

    $error = null;
    try {
        canalTelegram()->descargar(new ReferenciaArchivo('DOC-FILE-1'), $ruta);
    } catch (Throwable $e) {
        $error = $e;
    }
    @unlink($ruta);

    if ($escenario === 'éxito') {
        expect($error)->toBeNull();
    } else {
        expect($error)->toBeInstanceOf(CanalNoDisponible::class)
            ->and($error->getPrevious())->toBeNull()
            ->and($error->getMessage())->not->toContain(TOKEN_PRUEBA)->not->toContain('api.telegram.org')
            ->and($error->getTraceAsString())->not->toContain(TOKEN_PRUEBA);
    }

    foreach ($registros as $linea) {
        expect($linea)->not->toContain(TOKEN_PRUEBA)->not->toContain('api.telegram.org/file');
    }
})->with(['éxito', 'http 500', 'conexión']);

it('RF-11.10 enviarTexto también falla saneado ante errores de red', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: https://api.telegram.org/bot'.TOKEN_PRUEBA.'/sendMessage'));

    try {
        canalTelegram()->enviarTexto('900001', 'hola');
        $error = null;
    } catch (Throwable $e) {
        $error = $e;
    }

    expect($error)->toBeInstanceOf(CanalNoDisponible::class)
        ->and($error->getPrevious())->toBeNull()
        ->and($error->getMessage())->not->toContain(TOKEN_PRUEBA);
});

it('contrato: el comando facturia:telegram:webhook envía secret_token y allowed_updates', function () {
    $secreto = 'secreto-de-prueba_0123456789abcdefghij';
    config(['canal.telegram.webhook_secret' => $secreto, 'app.url' => 'https://ejemplo.invalid']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

    $this->artisan('facturia:telegram:webhook')->assertSuccessful();

    Http::assertSent(fn ($r) => str_contains($r->url(), '/setWebhook')
        && $r['secret_token'] === $secreto
        && $r['allowed_updates'] === ['message', 'callback_query']
        && $r['drop_pending_updates'] === true
        && str_contains($r['url'], '/webhooks/telegram'));
});

it('contrato: el comando facturia:telegram:webhook rechaza secretos cortos o con caracteres inválidos', function (string $secreto) {
    config(['canal.telegram.webhook_secret' => $secreto]);
    Http::fake();

    $this->artisan('facturia:telegram:webhook')->assertFailed();

    Http::assertNothingSent();
})->with([
    'corto' => 'abc123',
    'con espacios' => 'secreto con espacios 0123456789abcdefghij',
    'vacío' => '',
]);

it('M-2 el cliente HTTP no sigue redirecciones', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response('', 302, ['Location' => 'https://otro-host.invalid/captura']),
        'otro-host.invalid/*' => Http::response(['ok' => true, 'result' => []]),
    ]);

    expect(fn () => canalTelegram()->enviarTexto('900001', 'hola'))->toThrow(CanalNoDisponible::class);

    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'otro-host.invalid'));
});

const TOKEN_BOTON_TG = 'Tk3-_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789ab';

it('contrato: enviarTextoConBotones llama sendMessage con inline_keyboard y el token como callback_data', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

    canalTelegram()->enviarTextoConBotones('900001', 'No pude consultar.', new Boton('Reintentar', TOKEN_BOTON_TG));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/sendMessage')
        && (string) $r['chat_id'] === '900001'
        && $r['text'] === 'No pude consultar.'
        && $r['reply_markup']['inline_keyboard'] === [[['text' => 'Reintentar', 'callback_data' => TOKEN_BOTON_TG]]]);
});

it('contrato: acusarPulsacion llama answerCallbackQuery con el id de la pulsación y sin texto', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

    canalTelegram()->acusarPulsacion(new PulsacionBoton(Canal::Telegram, '900001', TOKEN_BOTON_TG, 'CBQ-0001'));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/answerCallbackQuery')
        && $r['callback_query_id'] === 'CBQ-0001'
        && ! isset($r['text']));
});

it('RF-11.10 los botones fallan saneados y sin token del bot en excepciones ni logs', function (string $operacion) {
    $registros = [];
    Log::listen(function ($evento) use (&$registros) {
        $registros[] = $evento->message.' '.json_encode($evento->context);
    });
    Http::fake(fn () => throw new ConnectionException('cURL error 6: https://api.telegram.org/bot'.TOKEN_PRUEBA.'/'.$operacion));

    try {
        if ($operacion === 'sendMessage') {
            canalTelegram()->enviarTextoConBotones('900001', 'hola', new Boton('Reintentar', TOKEN_BOTON_TG));
        } else {
            canalTelegram()->acusarPulsacion(new PulsacionBoton(Canal::Telegram, '900001', TOKEN_BOTON_TG, 'CBQ-0001'));
        }
        $error = null;
    } catch (Throwable $e) {
        $error = $e;
    }

    expect($error)->toBeInstanceOf(CanalNoDisponible::class)
        ->and($error->getPrevious())->toBeNull()
        ->and($error->getMessage())->not->toContain(TOKEN_PRUEBA)
        ->and($error->getTraceAsString())->not->toContain(TOKEN_PRUEBA)
        ->and(implode("\n", $registros))->not->toContain(TOKEN_PRUEBA);
})->with(['sendMessage', 'answerCallbackQuery']);
