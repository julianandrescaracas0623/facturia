<?php

use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Canal\Canal;
use App\Domain\Compartido\Dinero;
use App\Domain\Facturacion\EstadoCuv;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioAgente;
use Tests\Support\Sintetico;

const PREGUNTA_REINTENTO = 'facturas sin CUV de CC 1234567890';
const FORMATO_TOKEN = '/^[A-Za-z0-9_-]{43}$/';

/** Escenario con una factura sin CUV y la fuente caída; el LLM pide la herramienta en el primer turno. */
function reintentoCaido(): EscenarioAgente
{
    $e = EscenarioAgente::crear();
    $e->fake->conFacturas(Sintetico::factura('FAC-001', null, Dinero::pesos(1_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-05 08:00:00')));
    $e->fuente->caida = true;
    $e->modelo->llamarHerramienta('facturas_sin_cuv');

    return $e;
}

it('RF-00.6 ofrece un botón Reintentar cuando la fuente no está disponible', function () {
    $e = reintentoCaido();

    $e->enviar(PREGUNTA_REINTENTO);

    $con = $e->canal->enviadosConBotones();
    expect($con)->toHaveCount(1)
        ->and($con[0]['identidad'])->toBe(EscenarioAgente::IDENTIDAD)
        ->and($con[0]['texto'])->toBe(config('agente.mensajes.fuente_no_disponible'))
        ->and($con[0]['botones'])->toHaveCount(1)
        ->and($con[0]['botones'][0]->etiqueta)->toBe('Reintentar')
        ->and($con[0]['botones'][0]->token)->toMatch(FORMATO_TOKEN);

    // Solo el hash del token y la pregunta ya filtrada, cifrada (lectura cruda).
    $token = $con[0]['botones'][0]->token;
    $filas = DB::table('reintentos_pendientes')->get();
    expect($filas)->toHaveCount(1);
    $fila = (array) $filas[0];
    expect($fila['token_hash'])->toBe(hash('sha256', $token))
        ->and(json_encode($fila))->not->toContain($token)
        ->and($fila['pregunta'])->not->toContain('1234567890')->not->toContain('dato oculto')->not->toContain('facturas sin CUV')
        ->and($fila['canal'])->toBe('telegram')
        ->and($fila['identidad'])->toBe(EscenarioAgente::IDENTIDAD)
        ->and($fila['usado_en'])->toBeNull();
});

it('RF-00.6 los demás desenlaces de error no ofrecen botón', function (string $caso) {
    $e = EscenarioAgente::crear();
    $e->fake->conFacturas(Sintetico::factura('FAC-001', null, Dinero::pesos(1_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-05 08:00:00')));

    match ($caso) {
        'llm_no_disponible' => $e->modelo->fallar(),
        'sin_respuesta' => $e->modelo->responder(new RespuestaModelo([new BloqueTexto('cortado')], MotivoParada::LimiteTokens)),
        'plazo_agotado' => (function () use ($e) {
            $e->fuente->alLeer = fn () => $e->reloj->sleep(211);
            $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', ['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31'])->responderTexto('no debería llegar');
        })(),
    };

    $e->enviar('facturas de diciembre');

    expect($e->canal->enviadosConBotones())->toBe([])
        ->and($e->textosEnviados())->toHaveCount(1)
        ->and(DB::table('reintentos_pendientes')->count())->toBe(0);
})->with(['llm_no_disponible', 'sin_respuesta', 'plazo_agotado']);

it('RF-11.13 reprocesa solo la pregunta filtrada al pulsar Reintentar vigente', function () {
    $e = reintentoCaido();
    $e->enviar(PREGUNTA_REINTENTO);
    $token = $e->ultimoToken();

    $e->fuente->caida = false;
    $e->modelo->llamarHerramienta('facturas_sin_cuv')->responderTexto('Hay una factura sin CUV.');

    $e->pulsar($token, 'CBQ-0001');

    $solicitudes = $e->modelo->solicitudes();
    expect($solicitudes)->toHaveCount(3); // 1 del turno caído + 2 del reproceso
    $originales = EscenarioAgente::textosDe($solicitudes[0]);
    $reproceso = EscenarioAgente::textosDe($solicitudes[1]);
    $preguntaOriginal = end($originales)[1];
    expect(end($reproceso)[1])->toBe($preguntaOriginal)
        ->and($preguntaOriginal)->toContain('‹dato oculto›')->not->toContain('1234567890')
        ->and($e->todoLoEnviadoAlModelo())->not->toContain($token)->not->toContain('CBQ-0001')->not->toContain('reintento:')
        ->and($e->ultimoEnviado())->toContain('Hay una factura sin CUV.')
        ->and($e->canal->acuses())->toHaveCount(1)
        ->and($e->canal->acuses()[0]->idPulsacion)->toBe('CBQ-0001');

    // Reintento del job con la MISMA pulsación: no hay nueva solicitud al LLM ni nuevo envío (RF-06.11).
    $enviados = count($e->canal->enviados());
    $e->pulsar($token, 'CBQ-0001');

    expect($e->modelo->solicitudes())->toHaveCount(3)
        ->and($e->canal->enviados())->toHaveCount($enviados);
});

it('RF-11.14 rechaza un botón Reintentar usado, vencido o reemplazado sin consultar la fuente ni al LLM', function (Closure $preparar) {
    $e = reintentoCaido();
    $e->enviar(PREGUNTA_REINTENTO);
    $tokenOriginal = $e->ultimoToken();

    $token = $preparar($e, $tokenOriginal);

    $solicitudes = count($e->modelo->solicitudes());
    $lecturas = $e->fuente->lecturas;
    $enviados = count($e->canal->enviados());

    $e->pulsar($token, 'CBQ-0002');

    expect($e->ultimoEnviado())->toBe(config('canal.mensajes.boton_vencido'))
        ->and($e->canal->enviados())->toHaveCount($enviados + 1)
        ->and($e->modelo->solicitudes())->toHaveCount($solicitudes)
        ->and($e->fuente->lecturas)->toBe($lecturas);
})->with([
    'ya usado (otro idPulsacion)' => [function (EscenarioAgente $e, string $token) {
        $e->fuente->caida = false;
        $e->modelo->llamarHerramienta('facturas_sin_cuv')->responderTexto('Listo.');
        $e->pulsar($token, 'CBQ-0001');

        return $token;
    }],
    'vencido (10 min y 1 s)' => [function (EscenarioAgente $e, string $token) {
        $e->reloj->sleep(601);

        return $token;
    }],
    'reemplazado por un segundo fallo' => [function (EscenarioAgente $e, string $token) {
        $e->modelo->llamarHerramienta('facturas_sin_cuv');
        $e->enviar('otra consulta de facturas sin CUV');

        return $token;
    }],
    'anulado por un mensaje nuevo del usuario' => [function (EscenarioAgente $e, string $token) {
        $e->modelo->responderTexto('Hola.');
        $e->enviar('hola');

        return $token;
    }],
    'token inexistente' => [fn (EscenarioAgente $e, string $token) => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=')],
]);

it('RF-11.14 con 10 min exactos menos 1 s el botón todavía vale', function () {
    $e = reintentoCaido();
    $e->enviar(PREGUNTA_REINTENTO);
    $token = $e->ultimoToken();
    $e->fuente->caida = false;
    $e->modelo->llamarHerramienta('facturas_sin_cuv')->responderTexto('Listo.');
    $e->reloj->sleep(599);

    $e->pulsar($token, 'CBQ-0001');

    expect($e->ultimoEnviado())->toContain('Listo.');
});

it('RF-11.15 rechaza un botón Reintentar pulsado desde otra identidad o canal', function (string $identidad, string $canal) {
    $e = reintentoCaido();
    $e->enviar(PREGUNTA_REINTENTO);
    $token = $e->ultimoToken();
    $solicitudes = count($e->modelo->solicitudes());
    $lecturas = $e->fuente->lecturas;

    $e->pulsar($token, 'CBQ-0003', $identidad, Canal::from($canal));

    $enviados = $e->canal->enviados();
    expect($enviados[array_key_last($enviados)])->toBe(['identidad' => $identidad, 'texto' => config('canal.mensajes.boton_vencido')])
        ->and($e->modelo->solicitudes())->toHaveCount($solicitudes)
        ->and($e->fuente->lecturas)->toBe($lecturas);

    // El token del dueño sigue vigente y sin consumir.
    expect(DB::table('reintentos_pendientes')->where('token_hash', hash('sha256', $token))->value('usado_en'))->toBeNull();
    $e->fuente->caida = false;
    $e->modelo->llamarHerramienta('facturas_sin_cuv')->responderTexto('Listo para el dueño.');
    $e->pulsar($token, 'CBQ-0004');

    expect($e->ultimoEnviado())->toContain('Listo para el dueño.');
})->with([
    'otra identidad, mismo canal' => ['900002', 'telegram'],
    'misma identidad, otro canal' => [EscenarioAgente::IDENTIDAD, 'whatsapp'],
]);

it('RF-11.14 el turno fallido de la pulsación (fuente aún caída) ofrece un token nuevo', function () {
    $e = reintentoCaido();
    $e->enviar(PREGUNTA_REINTENTO);
    $primero = $e->ultimoToken();
    $e->modelo->llamarHerramienta('facturas_sin_cuv');

    $e->pulsar($primero, 'CBQ-0001');

    $segundo = $e->ultimoToken();
    expect($segundo)->toMatch(FORMATO_TOKEN)->not->toBe($primero)
        ->and($e->ultimoEnviado())->toBe(config('agente.mensajes.fuente_no_disponible'));
});
