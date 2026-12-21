<?php

use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\TipoMensaje;
use App\Infrastructure\Canal\Telegram\NormalizadorTelegram;
use Tests\Support\TelegramFixtures;

function normalizar(string $fixture): ?MensajeEntrante
{
    return (new NormalizadorTelegram)->normalizar(TelegramFixtures::update($fixture));
}

it('RF-17.4 normaliza el texto', function () {
    $m = normalizar('texto');

    expect($m->canal)->toBe(Canal::Telegram)
        ->and($m->identidad)->toBe('900001')
        ->and($m->tipo)->toBe(TipoMensaje::Texto)
        ->and($m->texto)->toBe('hola radi')
        ->and($m->archivo)->toBeNull()
        ->and($m->referencia)->toBeNull()
        ->and($m->idMensaje)->toBe('11');
});

it('RF-17.4 normaliza la nota de voz con duración y tamaño declarados', function () {
    $m = normalizar('voz');

    expect($m->tipo)->toBe(TipoMensaje::Voz)
        ->and($m->archivo->duracionSegundos)->toBe(7)
        ->and($m->archivo->tamanoBytes)->toBe(15000)
        ->and($m->archivo->tipoMime)->toBe('audio/ogg')
        ->and($m->referencia->valor)->toBe('VOZ-FILE-1');
});

it('RF-17.4 normaliza la foto tomando la variante de mayor tamaño y el pie', function () {
    $m = normalizar('foto');

    expect($m->tipo)->toBe(TipoMensaje::Foto)
        ->and($m->texto)->toBe('pie de foto')
        ->and($m->archivo->ancho)->toBe(1280)
        ->and($m->archivo->alto)->toBe(853)
        ->and($m->archivo->tamanoBytes)->toBe(98000)
        ->and($m->referencia->valor)->toBe('FOTO-L');
});

it('RF-17.4 normaliza el documento con nombre, MIME, tamaño y pie', function () {
    $m = normalizar('documento');

    expect($m->tipo)->toBe(TipoMensaje::Documento)
        ->and($m->texto)->toBe('adjunto de prueba')
        ->and($m->archivo->nombre)->toBe('lista.pdf')
        ->and($m->archivo->tipoMime)->toBe('application/pdf')
        ->and($m->archivo->tamanoBytes)->toBe(34567)
        ->and($m->referencia->valor)->toBe('DOC-FILE-1');
});

it('RF-17.4 clasifica como NoSoportado lo que no es texto, voz, foto ni documento', function (string $fixture) {
    expect(normalizar($fixture)->tipo)->toBe(TipoMensaje::NoSoportado);
})->with([
    'animation (Telegram envía también document)' => 'animacion',
    'sticker' => 'sticker',
    'video' => 'video',
    'ubicación' => 'ubicacion',
]);

it('RF-17.4 la referencia es opaca y no contiene URL ni token', function (string $fixture) {
    $m = normalizar($fixture);

    expect($m->referencia->valor)->not->toContain('http')
        ->not->toContain('api.telegram.org')
        ->not->toContain('/');
})->with(['voz', 'foto', 'documento']);

it('RF-17.4 ignora ediciones y mensajes de bots', function (string $fixture) {
    expect(normalizar($fixture))->toBeNull();
})->with(['editado', 'de_bot']);

it('RF-06.11 soporte: descarta el mensaje sin message_id utilizable', function (mixed $id) {
    $update = TelegramFixtures::update('texto');
    if ($id === null) {
        unset($update['message']['message_id']);
    } else {
        $update['message']['message_id'] = $id;
    }

    expect((new NormalizadorTelegram)->normalizar($update))->toBeNull();
})->with([
    'ausente' => [null],
    'cadena vacía' => [''],
]);

it('RF-11.16 normaliza una pulsación válida de su propio chat privado', function () {
    $p = (new NormalizadorTelegram)->normalizarPulsacion(TelegramFixtures::update('callback'));

    expect($p)->toBeInstanceOf(PulsacionBoton::class)
        ->and($p->canal)->toBe(Canal::Telegram)
        ->and($p->identidad)->toBe('900001')
        ->and($p->token)->toBe('Tk3-_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789ab')
        ->and($p->idPulsacion)->toBe('CBQ-0001');
});

it('RF-11.16 descarta pulsaciones que no son del propio chat privado o con datos sin formato', function (Closure $mutar) {
    $update = TelegramFixtures::update('callback');
    $mutar($update);

    expect((new NormalizadorTelegram)->normalizarPulsacion($update))->toBeNull();
})->with([
    'chat de grupo' => [function (array &$u) {
        $u['callback_query']['message']['chat']['type'] = 'group';
    }],
    'supergrupo' => [function (array &$u) {
        $u['callback_query']['message']['chat']['type'] = 'supergroup';
    }],
    'from.id distinto de chat.id' => [function (array &$u) {
        $u['callback_query']['from']['id'] = 900002;
    }],
    'from.is_bot' => [function (array &$u) {
        $u['callback_query']['from']['is_bot'] = true;
    }],
    'sin message' => [function (array &$u) {
        unset($u['callback_query']['message']);
    }],
    'mensaje inaccesible (date = 0)' => [function (array &$u) {
        $u['callback_query']['message']['date'] = 0;
    }],
    'con inline_message_id' => [function (array &$u) {
        $u['callback_query']['inline_message_id'] = 'INLINE-0001';
    }],
    'con game_short_name' => [function (array &$u) {
        $u['callback_query']['game_short_name'] = 'juego';
    }],
    'sin id de pulsación' => [function (array &$u) {
        $u['callback_query']['id'] = '';
    }],
    'data vacía' => [function (array &$u) {
        $u['callback_query']['data'] = '';
    }],
    'sin data' => [function (array &$u) {
        unset($u['callback_query']['data']);
    }],
    'data de 44 caracteres' => [function (array &$u) {
        $u['callback_query']['data'] = str_repeat('A', 44);
    }],
    'data de 43 caracteres con salto de línea final' => [function (array &$u) {
        $u['callback_query']['data'] = str_repeat('A', 43)."\n";
    }],
    'id de pulsación de 129 caracteres' => [function (array &$u) {
        $u['callback_query']['id'] = str_repeat('9', 129);
    }],
    'data de 65 bytes' => [function (array &$u) {
        $u['callback_query']['data'] = str_repeat('A', 65);
    }],
    'data con dos puntos' => [function (array &$u) {
        $u['callback_query']['data'] = str_repeat('A', 40).'ab:c';
    }],
    'data con espacios' => [function (array &$u) {
        $u['callback_query']['data'] = str_repeat('A', 40).'a b';
    }],
    'data con JSON' => [function (array &$u) {
        $u['callback_query']['data'] = '{"accion":"reintentar","id":1}';
    }],
    'data no cadena' => [function (array &$u) {
        $u['callback_query']['data'] = 12345;
    }],
]);

it('RF-11.16 un mensaje de texto no es una pulsación y una pulsación no es un mensaje', function () {
    $n = new NormalizadorTelegram;

    expect($n->normalizarPulsacion(TelegramFixtures::update('texto')))->toBeNull()
        ->and($n->normalizar(TelegramFixtures::update('callback')))->toBeNull();
});
