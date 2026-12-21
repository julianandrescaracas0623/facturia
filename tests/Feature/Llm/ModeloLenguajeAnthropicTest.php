<?php

use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Modelo\BloqueOpaco;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\ModeloNoDisponible;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\PromptSistema;
use App\Infrastructure\Llm\ClienteAnthropicFactory;
use App\Infrastructure\Llm\ModeloLenguajeAnthropic;
use App\Infrastructure\Llm\ParametrosAnthropic;
use App\Jobs\ProcesarMensajeJob;
use App\Models\TurnoConversacion;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Tests\Support\AnthropicFake;
use Tests\Support\EscenarioAgente;
use Tests\Support\RespuestasAnthropic as R;
use Tests\Support\Sintetico;

const BETA_FALLBACK = 'server-side-fallback-2026-07-01';

/** Dos vueltas: razonamiento firmado + tool_use, luego respuesta final. */
function anthDosVueltas(array $config = [], ?array $entrada = null): array
{
    $f = AnthropicFake::crear([R::conHerramienta('pendientes_por_facturar', $entrada), R::fin('Hay pendientes.')], $config);
    $e = $f->agenteReal();

    return [$f, $e];
}

/** @return list<string> todas las claves (a cualquier profundidad) de un valor decodificado. */
function anthClaves(mixed $valor): array
{
    $claves = [];
    if (is_array($valor)) {
        foreach ($valor as $k => $v) {
            if (is_string($k)) {
                $claves[] = $k;
            }
            array_push($claves, ...anthClaves($v));
        }
    }

    return $claves;
}

it('RF-06.6 envía el prompt de sistema versionado con cache_control en toda solicitud', function () {
    [$f, $e] = anthDosVueltas();

    $e->enviar('texto-del-usuario-xyz');

    $prompt = app(PromptSistema::class)->contenido();
    expect($f->solicitudes())->toBe(2);
    foreach ([1, 2] as $n) {
        $c = $f->cuerpo($n);
        expect($c['system'])->toHaveCount(1)
            ->and($c['system'][0]['type'])->toBe('text')
            ->and($c['system'][0]['text'])->toBe($prompt)
            ->and($c['system'][0]['cache_control'])->toBe(['type' => 'ephemeral']);
        // Nada del texto del usuario fuera de `messages` (prefijo cacheable estático).
        $sinMensajes = $c;
        unset($sinMensajes['messages']);
        expect(json_encode($sinMensajes))->not->toContain('texto-del-usuario-xyz');
    }
    // Prefijo cacheable: tools + system idénticos entre vueltas.
    expect(json_encode($f->cuerpo(2)['tools']))->toBe(json_encode($f->cuerpo(1)['tools']))
        ->and(json_encode($f->cuerpo(2)['system']))->toBe(json_encode($f->cuerpo(1)['system']));
});

it('RF-06.5 envía solo las herramientas del catálogo con strict y tool_choice auto', function () {
    [$f, $e] = anthDosVueltas();

    $e->enviar('pendientes');

    $esperadas = array_map(fn ($d) => $d->nombre, app(CatalogoHerramientas::class)->definiciones());
    $c = $f->cuerpo(1);
    expect($esperadas)->toHaveCount(4)
        ->and(array_column($c['tools'], 'name'))->toBe($esperadas)
        ->and($c['tool_choice'])->toBe(['type' => 'auto']);
    foreach ($c['tools'] as $tool) {
        // Sin `type` de herramienta de servidor (web_search, code_execution, bash, ...).
        expect($tool)->not->toHaveKey('type')
            ->and($tool['strict'])->toBeTrue()
            ->and($tool['input_schema']['additionalProperties'])->toBeFalse();
        // Palabras clave no admitidas por strict (incluye `pattern`: paso 0 de T3, sin confirmar).
        expect(array_intersect(anthClaves($tool['input_schema']), [
            'minLength', 'maxLength', 'minimum', 'maximum', 'multipleOf', 'pattern', 'format',
        ]))->toBe([]);
    }
    // Un esquema sin propiedades viaja como objeto `{}`, nunca como lista `[]`.
    $crudo = $f->cuerpo(1, asociativo: false);
    foreach ($crudo->tools as $tool) {
        if (property_exists($tool->input_schema, 'properties')) {
            expect($tool->input_schema->properties)->toBeObject();
        }
    }
});

it('RF-06.5 fija modelo, thinking adaptativo y esfuerzo explícitos', function () {
    [$f, $e] = anthDosVueltas();

    $e->enviar('pendientes');

    foreach ([1, 2] as $n) {
        $c = $f->cuerpo($n);
        expect($c['model'])->toBe('claude-opus-5-5')
            ->and($c['thinking'])->toBe(['type' => 'adaptive'])
            ->and($c['output_config'])->toBe(['effort' => 'low'])
            ->and($c['max_tokens'])->toBe(16000)
            ->and(array_key_exists('budget_tokens', $c['thinking']))->toBeFalse();
        foreach (['temperature', 'top_p', 'top_k', 'stop_sequences'] as $prohibida) {
            expect($c)->not->toHaveKey($prohibida);
        }
        // Sin prefill: el último mensaje es del usuario.
        expect(end($c['messages'])['role'])->toBe('user');
    }
});

it('RF-06.7 no agrega identidad del usuario ni metadatos a la solicitud', function () {
    [$f, $e] = anthDosVueltas();

    $e->procesar(EscenarioAgente::mensaje('pendientes', id: '55', identidad: '777123456'));

    $permitidas = ['model', 'max_tokens', 'thinking', 'output_config', 'system', 'tools', 'tool_choice', 'messages', 'fallbacks'];
    foreach ([1, 2] as $n) {
        $c = $f->cuerpo($n);
        expect(array_diff(array_keys($c), $permitidas))->toBe([])
            ->and($c)->not->toHaveKey('metadata')
            ->and($f->cuerpoCrudo($n))->not->toContain('777123456')
            ->and(json_encode($f->cabeceras($n)))->not->toContain('777123456');
    }
});

it('RF-06.8 entrega los resultados de herramienta como tool_result', function () {
    [$f, $e] = anthDosVueltas();
    $e->fake->conPendientes(Sintetico::pendiente('REF-001', Sintetico::eps('EPS-A', 'Entidad A')));

    $e->enviar('pendientes');

    $mensajes = $f->cuerpo(2)['messages'];
    $ultimo = end($mensajes);
    expect($ultimo['role'])->toBe('user')
        ->and($ultimo['content'])->toHaveCount(1)
        ->and($ultimo['content'][0]['type'])->toBe('tool_result')
        ->and($ultimo['content'][0]['tool_use_id'])->toBe('toolu_prueba_1')
        ->and($ultimo['content'][0]['content'])->toBeString()
        ->and(json_decode($ultimo['content'][0]['content'], true))->toHaveKey('grupos')
        ->and($ultimo['content'][0]['content'])->toContain('REF-001');
    // El resultado nunca viaja como texto suelto.
    foreach ($ultimo['content'] as $bloque) {
        expect($bloque['type'])->not->toBe('text');
    }
});

it('RF-06.8 marca is_error cuando la herramienta devuelve error', function () {
    [$f, $e] = anthDosVueltas(entrada: ['codigo_eps' => '../no-valido']);

    $e->enviar('pendientes');

    $mensajes = $f->cuerpo(2)['messages'];
    $bloque = end($mensajes)['content'][0];
    expect($bloque['type'])->toBe('tool_result')
        ->and($bloque['is_error'])->toBeTrue();
});

it('soporte RF-06.8 devuelve sin cambios el thinking firmado dentro del turno', function () {
    [$f, $e] = anthDosVueltas();

    $e->enviar('texto-de-historial');

    $asistente = $f->cuerpo(2)['messages'][1];
    expect($asistente['role'])->toBe('assistant')
        ->and($asistente['content'][0])->toEqual(R::thinking())
        ->and($asistente['content'][1]['type'])->toBe('tool_use')
        ->and($asistente['content'][1]['id'])->toBe('toolu_prueba_1')
        ->and($asistente['content'][1]['name'])->toBe('pendientes_por_facturar');
    // tool_use sin argumentos sale como objeto `{}`, nunca `[]`.
    $crudo = $f->cuerpo(2, asociativo: false);
    expect($crudo->messages[1]->content[1]->input)->toBeObject()->and((array) $crudo->messages[1]->content[1]->input)->toBe([]);
    // El thinking y su firma nunca llegan al historial guardado.
    expect(json_encode(TurnoConversacion::all()->toArray()))->not->toContain(R::FIRMA)->not->toContain('thinking');
});

it('soporte RF-06.8 devuelve redacted_thinking y fallback en su posición y forma de cable', function () {
    $f = AnthropicFake::crear([
        R::mensaje([R::redactedThinking(), R::bloqueFallback(), R::thinking(), R::usoHerramienta('consultas_abiertas')], 'tool_use'),
        R::fin(),
    ]);
    $e = $f->agenteReal();

    $e->enviar('consultas');

    $contenido = $f->cuerpo(2)['messages'][1]['content'];
    expect($contenido[0])->toEqual(R::redactedThinking())
        ->and($contenido[1])->toEqual(R::bloqueFallback())
        ->and($contenido[2])->toEqual(R::thinking())
        ->and($contenido[3]['type'])->toBe('tool_use');
});

it('RF-06.9 traduce todo error del proveedor a ModeloNoDisponible saneada', function (mixed $falla) {
    $f = AnthropicFake::crear([$falla]);

    $capturada = null;
    try {
        $f->modelo()->responder(AnthropicFake::solicitud('texto-secreto-usuario'));
    } catch (Throwable $t) {
        $capturada = $t;
    }

    expect($capturada)->toBeInstanceOf(ModeloNoDisponible::class)
        ->and($capturada->getPrevious())->toBeNull()
        ->and($capturada->getMessage())->toBe(ModeloNoDisponible::porFallo()->getMessage());
    $visible = $capturada->getMessage().$f->registro->todo();
    expect($visible)->not->toContain(R::KEY)
        ->not->toContain(R::CUERPO_ERROR)
        ->not->toContain('texto-secreto-usuario');
})->with([
    '400' => fn () => R::error(400),
    '401' => fn () => R::error(401),
    '403' => fn () => R::error(403),
    '404' => fn () => R::error(404),
    '413' => fn () => R::error(413),
    '429' => fn () => R::error(429),
    '500' => fn () => R::error(500),
    '504' => fn () => R::error(504),
    '529' => fn () => R::error(529),
    'sin conexión' => fn () => new ConnectException('falla con '.R::KEY, new Request('POST', '/v1/messages')),
    '200 con JSON inválido' => fn () => new Response(200, ['content-type' => 'application/json'], '{no es json '.R::CUERPO_ERROR),
]);

it('RF-06.9 informa error recuperable si el proveedor falla en medio del turno', function () {
    $f = AnthropicFake::crear([R::conHerramienta(), R::error(529)]);
    $e = $f->agenteReal();

    $e->enviar('pendientes');

    expect($e->textosEnviados())->toBe([config('agente.mensajes.llm_no_disponible')])
        ->and(TurnoConversacion::count())->toBe(0)
        ->and($f->solicitudes())->toBe(2);
});

it('RF-06.9 reintenta solo lo configurado', function () {
    // 529 → 200: una respuesta normal con exactamente 2 solicitudes.
    $f = AnthropicFake::crear([R::error(529), R::fin('Hola.')], ['max_reintentos' => 1]);
    $r = $f->modelo()->responder(AnthropicFake::solicitud());
    expect($r->texto())->toBe('Hola.')->and($f->solicitudes())->toBe(2);

    // 529 → 529: se rinde tras exactamente 2 solicitudes (no hay bucle propio).
    $f = AnthropicFake::crear([R::error(529), R::error(529), R::fin('no debe leerse')], ['max_reintentos' => 1]);
    expect(fn () => $f->modelo()->responder(AnthropicFake::solicitud()))->toThrow(ModeloNoDisponible::class)
        ->and($f->solicitudes())->toBe(2)
        ->and($f->mock->count())->toBe(1);
});

it('RF-06.12 descarta la respuesta cortada por límite de tokens', function () {
    $cortada = fn () => R::mensaje([
        R::texto('Respuesta a medias que no debe llegar'),
        R::usoHerramienta('pendientes_por_facturar', ['codigo_eps' => 'EPS-A']),
    ], 'max_tokens');

    $f = AnthropicFake::crear([$cortada()]);
    $r = $f->modelo()->responder(AnthropicFake::solicitud());
    expect($r->bloques)->toBe([])->and($r->motivo)->toBe(MotivoParada::LimiteTokens);

    $f = AnthropicFake::crear([$cortada()]);
    $e = $f->agenteReal();
    $e->enviar('pendientes');
    expect($e->textosEnviados())->toBe([config('agente.mensajes.sin_respuesta')])
        ->and($e->fuente->lecturas)->toBe(0)
        ->and(TurnoConversacion::count())->toBe(0);
});

it('RF-06.15 descarta la respuesta rechazada o incompleta sin ejecutar herramientas', function (string $caso) {
    $parcial = [R::texto('Texto parcial que no debe llegar'), R::usoHerramienta('pendientes_por_facturar')];
    $respuesta = match ($caso) {
        'refusal' => R::mensaje($parcial, 'refusal', ['stop_details' => ['type' => 'refusal', 'category' => 'bio', 'explanation' => 'EXPLICACION-NO-LOGUEAR']]),
        'pause_turn' => R::mensaje($parcial, 'pause_turn'),
        'stop_reason desconocido' => R::mensaje($parcial, 'motivo_nuevo_del_futuro'),
        'bloque desconocido' => R::mensaje([R::texto('Algo'), ['type' => 'bloque_del_futuro', 'dato' => 'x'], R::usoHerramienta('pendientes_por_facturar')], 'end_turn'),
    };

    $f = AnthropicFake::crear([$respuesta]);
    $r = $f->modelo()->responder(AnthropicFake::solicitud());
    expect($r->bloques)->toBe([])->and($r->motivo)->toBe(MotivoParada::Otro);

    $f = AnthropicFake::crear([clone $respuesta]);
    $respuesta->getBody()->rewind();
    $e = $f->agenteReal();
    $e->enviar('pendientes');
    expect($e->textosEnviados())->toBe([config('agente.mensajes.sin_respuesta')])
        ->and($e->fuente->lecturas)->toBe(0)
        ->and($f->solicitudes())->toBe(1);
    $log = $f->registro->todo();
    expect($log)->not->toContain('EXPLICACION-NO-LOGUEAR')->not->toContain('Texto parcial');
    if ($caso === 'refusal') {
        expect($log)->toContain('bio');
    }
})->with(['refusal', 'pause_turn', 'stop_reason desconocido', 'bloque desconocido']);

it('RF-06.15 solicita respaldo del servidor ante rechazos', function () {
    // Activado: cuerpo con fallbacks "default" y cabecera beta.
    $f = AnthropicFake::crear([R::fin()], ['fallback_servidor' => true]);
    $f->modelo()->responder(AnthropicFake::solicitud());
    expect($f->cuerpo(1)['fallbacks'])->toBe('default')
        ->and(implode(',', $f->cabeceras(1)['anthropic-beta'] ?? []))->toContain(BETA_FALLBACK);

    // Apagado: sin ambos.
    $f = AnthropicFake::crear([R::fin()], ['fallback_servidor' => false]);
    $f->modelo()->responder(AnthropicFake::solicitud());
    expect($f->cuerpo(1))->not->toHaveKey('fallbacks')
        ->and(implode(',', $f->cabeceras(1)['anthropic-beta'] ?? []))->not->toContain(BETA_FALLBACK);

    // Respuesta servida por el modelo de respaldo: bloque fallback opaco + texto normal.
    $f = AnthropicFake::crear([R::mensaje(
        [R::bloqueFallback(), R::texto('Respuesta del respaldo.')],
        'end_turn',
        [
            'model' => 'claude-respaldo-prueba',
            'usage' => [
                'input_tokens' => 10, 'output_tokens' => 20, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0,
                'iterations' => [
                    ['type' => 'message', 'input_tokens' => 5, 'output_tokens' => 0, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
                    ['type' => 'fallback_message', 'model' => 'claude-respaldo-prueba', 'input_tokens' => 10, 'output_tokens' => 20, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
                ],
            ],
        ],
    )]);
    $r = $f->modelo()->responder(AnthropicFake::solicitud());
    expect($r->motivo)->toBe(MotivoParada::FinTurno)
        ->and($r->bloques[0])->toBeInstanceOf(BloqueOpaco::class)
        ->and($r->bloques[0]->tipo)->toBe('fallback')
        ->and($r->bloques[0]->carga['to']['model'])->toBe('claude-respaldo-prueba')
        ->and($r->texto())->toBe('Respuesta del respaldo.');
    $log = $f->registro->todo();
    expect($log)->toContain('claude-respaldo-prueba')->toMatch('/respaldo/i');
});

// ---------------------------------------------------------------- soporte

it('soporte RF-06.5 traduce cada bloque y cada stop_reason de la tabla del ADR 0010 11.3 y 11.6', function () {
    $f = AnthropicFake::crear([
        R::mensaje([R::thinking(), R::redactedThinking(), R::texto('Hola'), R::usoHerramienta('consultas_abiertas', ['x' => 1], 'toolu_9')], 'tool_use'),
        R::fin('Fin.'),
    ]);

    $uso = $f->modelo()->responder(AnthropicFake::solicitud());

    expect($uso->motivo)->toBe(MotivoParada::UsoHerramienta)
        ->and($uso->bloques)->toHaveCount(4)
        ->and($uso->bloques[0])->toBeInstanceOf(BloqueOpaco::class)
        ->and($uso->bloques[0]->tipo)->toBe('thinking')
        ->and($uso->bloques[0]->carga['signature'])->toBe(R::FIRMA)
        ->and($uso->bloques[1]->tipo)->toBe('redacted_thinking')
        ->and($uso->bloques[1]->carga['data'])->toBe('DATOS-OPACOS-PRUEBA')
        ->and($uso->bloques[2])->toEqual(new BloqueTexto('Hola'))
        ->and($uso->bloques[3])->toEqual(new LlamadaHerramienta('toolu_9', 'consultas_abiertas', ['x' => 1]));

    $fin = $f->modelo()->responder(AnthropicFake::solicitud());
    expect($fin->motivo)->toBe(MotivoParada::FinTurno)->and($fin->texto())->toBe('Fin.');
});

it('soporte RF-06.9 el registro lleva una línea por llamada y solo metadatos', function () {
    $f = AnthropicFake::crear([R::mensaje([
        ['type' => 'thinking', 'thinking' => 'RAZONAMIENTO-SECRETO', 'signature' => R::FIRMA],
        R::texto('respuesta-secreta-abc'),
    ])]);

    $f->modelo()->responder(AnthropicFake::solicitud('texto-secreto-usuario'));

    expect($f->registro->registros)->toHaveCount(1);
    $log = $f->registro->todo();
    foreach (['claude-opus-5-5', 'end_turn', '111', '222', '333', '444'] as $metadato) {
        expect($log)->toContain($metadato);
    }
    foreach (['texto-secreto-usuario', 'respuesta-secreta-abc', 'RAZONAMIENTO-SECRETO', R::FIRMA, R::KEY, 'Prompt de sistema de prueba.', 'pendientes_por_facturar'] as $prohibido) {
        expect($log)->not->toContain($prohibido);
    }
});

it('soporte RF-06.9 aplica timeout y connect_timeout por intento en el cliente HTTP', function () {
    $f = AnthropicFake::crear([R::fin()], ['timeout_s' => 25, 'connect_timeout_s' => 5]);

    $f->modelo()->responder(AnthropicFake::solicitud());

    expect($f->opciones)->toHaveCount(1)
        ->and((float) $f->opciones[0]['timeout'])->toBe(25.0)
        ->and((float) $f->opciones[0]['connect_timeout'])->toBe(5.0);
});

it('soporte RF-06.9 pasa la API key de la config y no la del entorno', function () {
    putenv('ANTHROPIC_API_KEY=sk-ant-del-entorno-NO-REAL');
    putenv('ANTHROPIC_AUTH_TOKEN=token-del-entorno-NO-REAL');
    try {
        $f = AnthropicFake::crear([R::fin()]);
        $f->modelo()->responder(AnthropicFake::solicitud());
        $cabeceras = json_encode($f->cabeceras(1));
    } finally {
        putenv('ANTHROPIC_API_KEY');
        putenv('ANTHROPIC_AUTH_TOKEN');
    }

    expect($cabeceras)->toContain(R::KEY)
        ->not->toContain('del-entorno-NO-REAL');
});

it('soporte RF-06.9 la configuración inválida falla al resolver (falla cerrado)', function (array $config) {
    // Control: con configuración válida sí resuelve el adaptador.
    $f = AnthropicFake::crear();
    expect($f->modelo())->toBeInstanceOf(ModeloLenguajeAnthropic::class);

    $f = AnthropicFake::crear([], $config);
    expect(fn () => $f->modelo())->toThrow(InvalidArgumentException::class);
})->with([
    'esfuerzo fuera de low|medium|high' => [['esfuerzo' => 'extremo']],
    'esfuerzo vacío' => [['esfuerzo' => '']],
    'max_tokens cero' => [['max_tokens' => 0]],
    'max_tokens negativo' => [['max_tokens' => -1]],
]);

it('soporte RF-06.5 ParametrosAnthropic se arma desde la configuración', function () {
    $f = AnthropicFake::crear([], ['esfuerzo' => 'medium', 'max_reintentos' => 1]);

    $p = app(ParametrosAnthropic::class);

    expect($p->modelo)->toBe('claude-opus-5-5')
        ->and($p->maxTokens)->toBe(16000)
        ->and($p->timeoutS)->toBe(25)
        ->and($p->connectTimeoutS)->toBe(5)
        ->and($p->maxReintentos)->toBe(1)
        ->and($p->fallbackServidor)->toBeTrue();
});

it('soporte RF-06.5 la configuración versionada fija el contrato del ADR 0010 11.3', function () {
    $c = config('agente.anthropic');

    expect($c['modelo'])->toBe('claude-opus-5-5')
        ->and($c['esfuerzo'])->toBe('low')
        ->and($c['max_tokens'])->toBe(16000)
        ->and($c['timeout_s'])->toBe(25)
        ->and($c['connect_timeout_s'])->toBe(5)
        ->and($c['max_reintentos'])->toBe(1)
        ->and($c['fallback_servidor'])->toBeTrue()
        ->and(array_key_exists('api_key', $c))->toBeTrue();
});

it('soporte RF-06.12 invariante de tiempos: las vueltas del agente caben en el timeout del job', function () {
    $c = config('agente.anthropic');
    expect($c['timeout_s'] ?? null)->toBeInt()->toBeGreaterThan(0)
        ->and($c['max_reintentos'] ?? null)->toBeInt();

    // Por llamada: cada intento hasta timeout_s y, entre intentos, la espera del SDK
    // acotada por ESPERA_MAX_REINTENTO_S (Retry-After del proveedor se descarta).
    $porLlamada = $c['timeout_s'] * ($c['max_reintentos'] + 1) + $c['max_reintentos'] * ClienteAnthropicFactory::ESPERA_MAX_REINTENTO_S;
    $peorCaso = config('agente.max_iteraciones') * $porLlamada + 30;

    expect(ClienteAnthropicFactory::ESPERA_MAX_REINTENTO_S)->toBe(2.0);

    expect($peorCaso)->toBeLessThanOrEqual((new ProcesarMensajeJob(EscenarioAgente::mensaje()))->timeout);
});

it('soporte RF-06.16 invariante de tiempos: plazo del turno + operación más larga + margen caben en el timeout del job', function () {
    $c = config('agente.anthropic');
    $llamadaLlm = $c['timeout_s'] * ($c['max_reintentos'] + 1) + $c['max_reintentos'] * ClienteAnthropicFactory::ESPERA_MAX_REINTENTO_S;
    $lecturaFuente = 0; // Fake; con el conector real (P-08) entra su timeout máximo por lectura.
    $peor = config('agente.plazo_turno_s') + max($llamadaLlm, $lecturaFuente) + 30;

    expect($llamadaLlm)->toBe(52.0)
        ->and($peor)->toBe(292.0)
        ->and($peor)->toBeLessThanOrEqual((new ProcesarMensajeJob(EscenarioAgente::mensaje()))->timeout);
});

it('soporte RF-06.9 .env.example deja ANTHROPIC_API_KEY vacía', function () {
    $env = file_get_contents(base_path('.env.example'));

    expect($env)->toMatch('/^ANTHROPIC_API_KEY=$/m');
});
