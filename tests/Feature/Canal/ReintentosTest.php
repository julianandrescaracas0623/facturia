<?php

use App\Application\Canal\Canal;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\Reintentos;
use App\Models\ReintentoPendiente;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

const AHORA_REINTENTO = '2026-12-20 15:30:00';

function ahoraRe(string $mas = '+0 seconds'): DateTimeImmutable
{
    return (new DateTimeImmutable(AHORA_REINTENTO, new DateTimeZone('UTC')))->modify($mas);
}

function puls(string $token, string $id = 'CBQ-1', string $identidad = '900001', Canal $canal = Canal::Telegram): PulsacionBoton
{
    return new PulsacionBoton($canal, $identidad, $token, $id);
}

it('RF-11.13 ofrecer devuelve un token de 32 bytes base64url y guarda solo su hash y la pregunta cifrada', function () {
    $token = app(Reintentos::class)->ofrecer(Canal::Telegram, '900001', 'pregunta ya filtrada', ahoraRe());

    expect($token)->toMatch('/^[A-Za-z0-9_-]{43}$/');
    $fila = (array) DB::table('reintentos_pendientes')->first();
    expect($fila['token_hash'])->toBe(hash('sha256', $token))
        ->and(json_encode($fila))->not->toContain($token)
        ->and($fila['pregunta'])->not->toContain('pregunta ya filtrada')
        ->and(ReintentoPendiente::first()->pregunta)->toBe('pregunta ya filtrada')
        ->and(Carbon::parse($fila['expira_en'], 'UTC')->equalTo(Carbon::parse('2026-12-20 15:40:00', 'UTC')))->toBeTrue();
});

it('RF-11.13 consumir devuelve el mensaje sintético con la pregunta guardada y un idMensaje estable', function () {
    $r = app(Reintentos::class);
    $token = $r->ofrecer(Canal::Telegram, '900001', 'pregunta ya filtrada', ahoraRe());

    $m = $r->consumir(puls($token), ahoraRe('+1 minute'));

    expect($m->texto)->toBe('pregunta ya filtrada')
        ->and($m->canal)->toBe(Canal::Telegram)
        ->and($m->identidad)->toBe('900001')
        ->and($m->idMensaje)->toBe('reintento:'.substr(hash('sha256', $token), 0, 32));
});

it('RF-11.14 consumir es de un solo uso, pero la misma pulsación (reintento del job) recibe el mismo mensaje', function () {
    $r = app(Reintentos::class);
    $token = $r->ofrecer(Canal::Telegram, '900001', 'p', ahoraRe());

    $primero = $r->consumir(puls($token, 'CBQ-1'), ahoraRe('+1 minute'));
    $mismo = $r->consumir(puls($token, 'CBQ-1'), ahoraRe('+2 minutes'));
    $otro = $r->consumir(puls($token, 'CBQ-2'), ahoraRe('+2 minutes'));

    expect($primero)->not->toBeNull()
        ->and($mismo)->toEqual($primero)
        ->and($otro)->toBeNull();
});

it('RF-11.14 consumir rechaza en el segundo exacto de vencimiento y ofrecer anula los pendientes previos', function () {
    $r = app(Reintentos::class);
    $viejo = $r->ofrecer(Canal::Telegram, '900001', 'a', ahoraRe());
    $nuevo = $r->ofrecer(Canal::Telegram, '900001', 'b', ahoraRe('+1 minute'));

    expect($r->consumir(puls($viejo), ahoraRe('+2 minutes')))->toBeNull()
        ->and($r->consumir(puls($nuevo), ahoraRe('+11 minutes')))->toBeNull() // expira_en = +11 min exactos
        ->and($r->consumir(puls($nuevo), ahoraRe('+10 minutes 59 seconds')))->not->toBeNull();
});

it('RF-11.14 anular invalida los pendientes de la identidad y no los de otra', function () {
    $r = app(Reintentos::class);
    $a = $r->ofrecer(Canal::Telegram, '900001', 'a', ahoraRe());
    $b = $r->ofrecer(Canal::Telegram, '900002', 'b', ahoraRe());

    $r->anular(Canal::Telegram, '900001', ahoraRe('+1 minute'));

    expect($r->consumir(puls($a), ahoraRe('+2 minutes')))->toBeNull()
        ->and($r->consumir(puls($b, 'CBQ-9', '900002'), ahoraRe('+2 minutes')))->not->toBeNull();
});

it('RF-11.15 consumir exige el par (canal, identidad) y no gasta el token ante otro par', function () {
    $r = app(Reintentos::class);
    $token = $r->ofrecer(Canal::Telegram, '900001', 'p', ahoraRe());

    expect($r->consumir(puls($token, 'X1', '900002'), ahoraRe('+1 minute')))->toBeNull()
        ->and($r->consumir(puls($token, 'X2', '900001', Canal::Whatsapp), ahoraRe('+1 minute')))->toBeNull()
        ->and($r->consumir(puls($token, 'X3'), ahoraRe('+1 minute')))->not->toBeNull();
});

it('RF-11.14 la purga elimina los reintentos vencidos hace más de vigencia_min y está programada', function () {
    $r = app(Reintentos::class);
    $r->ofrecer(Canal::Telegram, '900001', 'vencido', ahoraRe());
    $r->ofrecer(Canal::Telegram, '900002', 'reciente', ahoraRe('+20 minutes'));

    Carbon::setTestNow(Carbon::parse('2026-12-20 16:01:00', 'UTC')); // la 1.ª venció a las 15:40: hace 21 min
    Artisan::call('model:prune', ['--model' => [ReintentoPendiente::class]]);

    expect(ReintentoPendiente::count())->toBe(1);

    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'model:prune') && str_contains($e->command, class_basename(ReintentoPendiente::class)));
    expect($eventos)->toHaveCount(1);
});
