<?php

use App\Application\Canal\CanalMensajeria;
use App\Infrastructure\Canal\CanalEnMemoria;
use App\Infrastructure\Canal\Telegram\CanalTelegram;
use App\Providers\CanalServiceProvider;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Queue;

/** Simula el entorno/config: olvida lo ligado y vuelve a registrar el provider. */
function religarCanal(?string $mensajeria, ?string $entorno = null): void
{
    config(['canal.mensajeria' => $mensajeria, 'canal.telegram.token' => 'TOKEN-FALSO-PARA-PRUEBAS']);
    if ($entorno !== null) {
        app()['env'] = $entorno;
    }
    unset(app()[CanalMensajeria::class]);
    app()->register(CanalServiceProvider::class, force: true);
}

it('RF-17.2 liga el adaptador indicado por la configuración', function (string $valor, string $clase) {
    religarCanal($valor);

    expect(app(CanalMensajeria::class))->toBeInstanceOf($clase);
})->with([
    'telegram' => ['telegram', CanalTelegram::class],
    'memoria (testing)' => ['memoria', CanalEnMemoria::class],
]);

it('RF-17.3 no procesa mensajes con canal ausente o desconocido', function (?string $valor) {
    religarCanal($valor);

    expect(fn () => app(CanalMensajeria::class))->toThrow(BindingResolutionException::class);

    Queue::fake();
    config(['canal.telegram.webhook_secret' => 'secreto-de-prueba_0123456789abcdefghij']);
    $this->postJson('/webhooks/telegram', ['update_id' => 1], [
        'X-Telegram-Bot-Api-Secret-Token' => 'secreto-de-prueba_0123456789abcdefghij',
    ])->assertNotFound();
    Queue::assertNothingPushed();
})->with([
    'null' => [null],
    'vacío' => [''],
    'whatsapp (sin adaptador)' => ['whatsapp'],
    'otro' => ['otro'],
]);

it('RF-17.7 no liga CanalEnMemoria fuera de local o testing', function (string $entorno) {
    religarCanal('memoria', $entorno);

    expect(fn () => app(CanalMensajeria::class))->toThrow(BindingResolutionException::class);
})->with([
    'production' => 'production',
    'staging' => 'staging',
    'vacío' => '',
    'LOCAL en mayúsculas' => 'LOCAL',
]);
