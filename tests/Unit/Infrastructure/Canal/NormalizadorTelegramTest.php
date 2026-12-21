<?php

use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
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
