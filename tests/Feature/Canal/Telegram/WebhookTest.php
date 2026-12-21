<?php

use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Respondedor;
use App\Application\Canal\Respuesta;
use App\Jobs\ProcesarMensajeJob;
use App\Jobs\ProcesarPulsacionJob;
use App\Models\IdentidadCanal;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Tests\Support\TelegramFixtures;

const SECRETO_PRUEBA = 'secreto-de-prueba_0123456789abcdefghij';

beforeEach(function () {
    config([
        'canal.mensajeria' => 'telegram',
        'canal.telegram.token' => 'TOKEN-FALSO-PARA-PRUEBAS',
        'canal.telegram.webhook_secret' => SECRETO_PRUEBA,
    ]);
    Cache::flush();
    Queue::fake();
    Http::fake();
    autorizarIdentidad('900001');
});

function autorizarIdentidad(string $identidad): void
{
    IdentidadCanal::query()->create([
        'canal' => 'telegram',
        'identidad' => $identidad,
        'user_id' => User::factory()->create()->id,
    ]);
}

/** Update de texto con update_id y chat.id dados (ids ficticios). */
function updateDe(int $updateId, int $chatId = 900001): array
{
    return TelegramFixtures::update('texto', [
        'update_id' => $updateId,
        'message' => ['chat' => ['id' => $chatId], 'from' => ['id' => $chatId]],
    ]);
}

function publicar(array $update, ?string $secreto = SECRETO_PRUEBA)
{
    $cabeceras = $secreto === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $secreto];

    return test()->postJson('/webhooks/telegram', $update, $cabeceras);
}

it('RF-11.1 rechaza la actualización sin el secreto configurado', function (?string $enviado, ?string $configurado) {
    config(['canal.telegram.webhook_secret' => $configurado]);

    publicar(TelegramFixtures::update('texto'), $enviado)->assertForbidden();

    Queue::assertNothingPushed();
})->with([
    'sin cabecera' => [null, SECRETO_PRUEBA],
    'secreto erróneo' => ['otro-secreto', SECRETO_PRUEBA],
    'secreto configurado vacío y cabecera vacía' => ['', ''],
    'secreto configurado ausente y cabecera cualquiera' => ['x', null],
]);

it('RF-11.3 descarta mensajes de chats no privados', function (string $tipo) {
    $update = TelegramFixtures::update('texto', ['message' => ['chat' => ['type' => $tipo]]]);

    publicar($update)->assertOk();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with(['group', 'supergroup', 'channel']);

it('RF-11.11 descarta una actualización con update_id repetido', function () {
    $update = TelegramFixtures::update('texto');

    publicar($update)->assertOk();
    publicar($update)->assertOk();

    Queue::assertPushed(ProcesarMensajeJob::class, 1);
});

it('RF-11.12 responde 200 y encola el procesamiento cifrado', function () {
    $respondedor = new class implements Respondedor
    {
        public int $llamadas = 0;

        public function responder(MensajeEntrante $mensaje): ?Respuesta
        {
            $this->llamadas++;

            return new Respuesta('x');
        }

        public function marcarEntregada(MensajeEntrante $mensaje): void {}
    };
    app()->instance(Respondedor::class, $respondedor);

    publicar(TelegramFixtures::update('texto'))->assertOk();

    Queue::assertPushed(
        ProcesarMensajeJob::class,
        fn (ProcesarMensajeJob $job) => $job->mensaje->texto === 'hola radi'
            && $job instanceof ShouldBeEncrypted,
    );
    expect($respondedor->llamadas)->toBe(0);
    Http::assertNothingSent();
});

it('RF-17.4 el webhook encola el mensaje normalizado y no el update crudo', function () {
    publicar(TelegramFixtures::update('texto'))->assertOk();

    Queue::assertPushed(ProcesarMensajeJob::class, function (ProcesarMensajeJob $job) {
        return $job->mensaje->identidad === '900001'
            && $job->mensaje->canal === Canal::Telegram;
    });
});

it('I-1 descarta sin encolar la identidad no autorizada y lo registra sin contenido', function () {
    $registros = [];
    Log::listen(function (MessageLogged $evento) use (&$registros) {
        $registros[] = $evento;
    });

    publicar(updateDe(700100, 900099))->assertOk();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    expect($registros)->toHaveCount(1)
        ->and($registros[0]->level)->toBe('warning')
        ->and($registros[0]->context)->toBe([
            'canal' => 'telegram',
            'identidad' => '900099',
            'tipo' => 'texto',
        ])
        ->and(json_encode($registros[0]))->not->toContain('hola radi');
});

it('I-1 limita por IP solo las peticiones sin secreto válido', function () {
    config(['canal.webhook_por_minuto' => 2]);

    publicar(updateDe(700201), 'malo')->assertForbidden();
    publicar(updateDe(700202), 'malo')->assertForbidden();
    publicar(updateDe(700203), 'malo')->assertTooManyRequests();

    // La misma IP con secreto válido no comparte ese cupo.
    publicar(updateDe(700204))->assertOk();
    Queue::assertPushed(ProcesarMensajeJob::class, 1);
});

it('I-1 con secreto válido limita por identidad y un extraño no agota el cupo de otro', function () {
    config(['canal.webhook_por_identidad_por_minuto' => 2]);

    publicar(updateDe(700301, 900099))->assertOk();
    publicar(updateDe(700302, 900099))->assertOk();
    publicar(updateDe(700303, 900099))->assertTooManyRequests();

    publicar(updateDe(700304))->assertOk();
    publicar(updateDe(700305))->assertOk();
    publicar(updateDe(700306))->assertTooManyRequests();

    Queue::assertPushed(ProcesarMensajeJob::class, 2);
});

it('M-1 si encolar falla, olvida la deduplicación para que el reintento se procese', function () {
    $cola = new class(app()) extends QueueFake
    {
        public bool $fallar = true;

        public function push($job, $data = '', $queue = null)
        {
            if ($this->fallar) {
                $this->fallar = false;
                throw new RuntimeException('cola no disponible');
            }

            return parent::push($job, $data, $queue);
        }
    };
    Queue::swap($cola);

    publicar(updateDe(700401))->assertServerError();
    publicar(updateDe(700401))->assertOk();

    $cola->assertPushed(ProcesarMensajeJob::class, 1);
});

it('M-4 acepta sin encolar una actualización sin update_id entero', function (mixed $updateId) {
    $update = TelegramFixtures::update('texto');
    if ($updateId === 'ausente') {
        unset($update['update_id']);
    } else {
        $update['update_id'] = $updateId;
    }

    publicar($update)->assertOk();

    Queue::assertNothingPushed();
})->with([
    'ausente' => ['ausente'],
    'cadena' => ['700001'],
    'decimal' => [700001.5],
    'nulo' => [null],
]);

it('M-4 responde 404 cuando el canal activo no es telegram', function () {
    config(['canal.mensajeria' => 'memoria']);

    publicar(TelegramFixtures::update('texto'))->assertNotFound();

    Queue::assertNothingPushed();
});

it('M-4 la ruta del webhook tiene throttle y no está en el grupo web', function () {
    $middleware = Route::getRoutes()->getByName('webhooks.telegram')->gatherMiddleware();

    expect(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')))->toBeTrue()
        ->and($middleware)->not->toContain('web');
});

const TOKEN_BOTON_PRUEBA = 'Tk3-_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789ab';

/** Update de callback_query con update_id y chat.id dados (ids ficticios). */
function pulsacionDe(int $updateId, int $chatId = 900001): array
{
    return TelegramFixtures::update('callback', [
        'update_id' => $updateId,
        'callback_query' => ['from' => ['id' => $chatId], 'message' => ['chat' => ['id' => $chatId]]],
    ]);
}

it('RF-11.16 no encola callback_query inválidos', function (Closure $mutar) {
    $update = pulsacionDe(700601);
    $mutar($update);

    publicar($update)->assertOk();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with([
    'grupo' => [function (array &$u) {
        $u['callback_query']['message']['chat']['type'] = 'group';
    }],
    'from.id distinto de chat.id' => [function (array &$u) {
        $u['callback_query']['from']['id'] = 900002;
    }],
    'data sin formato' => [function (array &$u) {
        $u['callback_query']['data'] = '{"x":1}';
    }],
    'con inline_message_id' => [function (array &$u) {
        $u['callback_query']['inline_message_id'] = 'INLINE-1';
    }],
]);

it('RF-11.1 rechaza un callback_query sin el secreto', function () {
    publicar(pulsacionDe(700602), null)->assertForbidden();

    Queue::assertNothingPushed();
});

it('RF-11.16 encola cifrada la pulsación válida de una identidad autorizada, sin acusar desde el webhook', function () {
    publicar(pulsacionDe(700603))->assertOk();

    Queue::assertPushed(
        ProcesarPulsacionJob::class,
        fn (ProcesarPulsacionJob $job) => $job->pulsacion->canal === Canal::Telegram
            && $job->pulsacion->identidad === '900001'
            && $job->pulsacion->token === TOKEN_BOTON_PRUEBA
            && $job->pulsacion->idPulsacion === 'CBQ-0001'
            && $job instanceof ShouldBeEncrypted,
    );
    Queue::assertNotPushed(ProcesarMensajeJob::class);
    Http::assertNothingSent(); // el acuse (answerCallbackQuery) lo hace el job (RF-11.12)
});

it('RF-11.2 y RF-11.16 descarta sin encolar la pulsación de una identidad no autorizada y no registra los datos del botón', function () {
    $registros = [];
    Log::listen(function (MessageLogged $evento) use (&$registros) {
        $registros[] = $evento;
    });

    publicar(pulsacionDe(700604, 900099))->assertOk();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    expect($registros)->not->toBeEmpty()
        ->and(json_encode($registros))->not->toContain(TOKEN_BOTON_PRUEBA);
});

it('RF-11.11 un update_id repetido de callback_query encola un solo job', function () {
    publicar(pulsacionDe(700605))->assertOk();
    publicar(pulsacionDe(700605))->assertOk();

    Queue::assertPushed(ProcesarPulsacionJob::class, 1);
});

it('RF-11.16 el webhook no registra el token del botón en ningún log', function () {
    $registros = [];
    Log::listen(function (MessageLogged $evento) use (&$registros) {
        $registros[] = $evento;
    });

    publicar(pulsacionDe(700606))->assertOk();
    publicar(pulsacionDe(700607, 900099))->assertOk();

    expect(json_encode($registros))->not->toContain(TOKEN_BOTON_PRUEBA);
});
