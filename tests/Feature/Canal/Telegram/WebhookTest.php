<?php

use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\Respondedor;
use App\Jobs\ProcesarMensajeJob;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
});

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

        public function responder(MensajeEntrante $mensaje): string
        {
            $this->llamadas++;

            return 'x';
        }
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
