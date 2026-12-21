<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Application\Agente\Modelo\Bloque;
use App\Application\Agente\Modelo\BloqueOpaco;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\DefinicionHerramienta;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\MensajeModelo;
use App\Application\Agente\Modelo\MotivoParada;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Agente\Modelo\ResultadoHerramienta;
use App\Application\Agente\Modelo\Rol;
use App\Application\Agente\Modelo\SolicitudModelo;
use LogicException;
use stdClass;
use UnexpectedValueException;

/**
 * Mapeo puro entre el puerto ModeloLenguaje y el API de mensajes de Anthropic
 * (ADR 0010 11.3 y 11.6). Trabaja con la forma de cable (snake_case), que el
 * SDK envía tal cual dentro de los parámetros, y con el cuerpo de respuesta
 * decodificado (no con las clases del SDK: un tipo de bloque desconocido no
 * debe confundirse con uno conocido).
 */
final class TraductorAnthropic
{
    public const BETA_FALLBACK = 'server-side-fallback-2026-07-01';

    /** Bloques del proveedor que vuelven sin cambios dentro del turno. */
    private const TIPOS_OPACOS = ['thinking', 'redacted_thinking', 'fallback'];

    /**
     * Parámetros de `beta->messages->create` (claves de primer nivel en
     * camelCase, como los argumentos del SDK). Lista blanca: nada de
     * `metadata`, muestreo, `stop_sequences` ni herramientas de servidor.
     *
     * @return array<string, mixed>
     */
    public static function parametros(SolicitudModelo $solicitud, ParametrosAnthropic $p): array
    {
        $parametros = [
            'model' => $p->modelo,
            'maxTokens' => $p->maxTokens,
            'thinking' => ['type' => 'adaptive'],
            'outputConfig' => ['effort' => $p->esfuerzo],
            'system' => [[
                'type' => 'text',
                'text' => $solicitud->sistema,
                'cache_control' => ['type' => 'ephemeral'],
            ]],
            'tools' => array_map(self::herramienta(...), $solicitud->herramientas),
            'toolChoice' => ['type' => 'auto'],
            'messages' => array_map(self::mensaje(...), $solicitud->mensajes),
        ];

        if ($p->fallbackServidor) {
            $parametros['fallbacks'] = 'default';
            $parametros['betas'] = [self::BETA_FALLBACK];
        }

        return $parametros;
    }

    /**
     * Cuerpo decodificado → RespuestaModelo. Solo `end_turn` y `tool_use`
     * conservan bloques; cualquier otro motivo, o un tipo de bloque
     * desconocido, deja la respuesta sin bloques (sin datos parciales).
     *
     * @param  array<mixed>  $cuerpo
     *
     * @throws UnexpectedValueException si el cuerpo no tiene la forma esperada
     */
    public static function respuesta(array $cuerpo): RespuestaModelo
    {
        $motivo = match ($cuerpo['stop_reason'] ?? null) {
            'end_turn' => MotivoParada::FinTurno,
            'tool_use' => MotivoParada::UsoHerramienta,
            'max_tokens' => MotivoParada::LimiteTokens,
            default => MotivoParada::Otro,
        };

        if (! in_array($motivo, [MotivoParada::FinTurno, MotivoParada::UsoHerramienta], true)) {
            return new RespuestaModelo([], $motivo);
        }

        $contenido = $cuerpo['content'] ?? null;
        if (! is_array($contenido) || ! array_is_list($contenido)) {
            throw new UnexpectedValueException('Respuesta sin contenido válido.');
        }

        if (self::tipoDesconocido($contenido) !== null) {
            return new RespuestaModelo([], MotivoParada::Otro);
        }

        return new RespuestaModelo(array_map(self::bloqueRespuesta(...), $contenido), $motivo);
    }

    /**
     * Metadatos registrables de una respuesta (ADR 0010 11.9): nunca texto,
     * argumentos, thinking ni `stop_details.explanation`.
     *
     * @param  array<mixed>  $cuerpo
     * @return array<string, mixed>
     */
    public static function metadatos(array $cuerpo): array
    {
        $uso = is_array($cuerpo['usage'] ?? null) ? $cuerpo['usage'] : [];
        $iteraciones = is_array($uso['iterations'] ?? null) ? $uso['iterations'] : [];
        $respaldo = false;
        foreach ($iteraciones as $iteracion) {
            if (is_array($iteracion) && ($iteracion['type'] ?? null) === 'fallback_message') {
                $respaldo = true;
            }
        }

        $detalles = is_array($cuerpo['stop_details'] ?? null) ? $cuerpo['stop_details'] : [];
        $contenido = is_array($cuerpo['content'] ?? null) ? $cuerpo['content'] : [];

        return array_filter([
            'modelo_respuesta' => self::sano($cuerpo['model'] ?? null, '/^[A-Za-z0-9._@-]{1,80}$/'),
            'stop_reason' => self::sano($cuerpo['stop_reason'] ?? null, '/^[a-z_]{1,40}$/'),
            'categoria_rechazo' => self::sano($detalles['category'] ?? null, '/^[a-z_]{1,40}$/'),
            'tipo_bloque_desconocido' => self::sano(self::tipoDesconocido($contenido), '/^[a-z_]{1,40}$/'),
            'input_tokens' => self::entero($uso['input_tokens'] ?? null),
            'output_tokens' => self::entero($uso['output_tokens'] ?? null),
            'cache_creation_input_tokens' => self::entero($uso['cache_creation_input_tokens'] ?? null),
            'cache_read_input_tokens' => self::entero($uso['cache_read_input_tokens'] ?? null),
            'respaldo' => $respaldo,
        ], fn (mixed $v) => $v !== null);
    }

    /** @return array<string, mixed> */
    private static function herramienta(DefinicionHerramienta $d): array
    {
        return [
            'name' => $d->nombre,
            'description' => $d->descripcion,
            'input_schema' => self::esquema($d->esquemaEntrada),
            'strict' => true,
        ];
    }

    /**
     * `properties` vacío debe viajar como objeto `{}`, no como lista `[]`.
     *
     * @param  array<mixed>  $esquema
     * @return array<mixed>
     */
    private static function esquema(array $esquema): array
    {
        foreach ($esquema as $clave => $valor) {
            if ($clave === 'properties' && $valor === []) {
                $esquema[$clave] = new stdClass;
            } elseif (is_array($valor)) {
                $esquema[$clave] = self::esquema($valor);
            }
        }

        return $esquema;
    }

    /** @return array{role: string, content: list<mixed>} */
    private static function mensaje(MensajeModelo $m): array
    {
        return [
            'role' => match ($m->rol) {
                Rol::Usuario => 'user',
                Rol::Asistente => 'assistant',
            },
            'content' => array_map(self::bloqueSolicitud(...), $m->bloques),
        ];
    }

    /** @return array<mixed> */
    private static function bloqueSolicitud(Bloque $b): array
    {
        return match (true) {
            $b instanceof BloqueTexto => ['type' => 'text', 'text' => $b->texto],
            $b instanceof LlamadaHerramienta => [
                'type' => 'tool_use',
                'id' => $b->id,
                'name' => $b->nombre,
                'input' => $b->argumentos === [] ? new stdClass : $b->argumentos,
            ],
            $b instanceof ResultadoHerramienta => [
                'type' => 'tool_result',
                'tool_use_id' => $b->idLlamada,
                'content' => $b->contenido,
                ...($b->esError ? ['is_error' => true] : []),
            ],
            $b instanceof BloqueOpaco => $b->carga,
            default => throw new LogicException('Bloque sin traducción al proveedor.'),
        };
    }

    private static function bloqueRespuesta(mixed $b): Bloque
    {
        if (! is_array($b)) {
            throw new UnexpectedValueException('Bloque de respuesta inválido.');
        }

        $tipo = $b['type'];

        if (in_array($tipo, self::TIPOS_OPACOS, true)) {
            return new BloqueOpaco($tipo, $b);
        }

        if ($tipo === 'text' && is_string($b['text'] ?? null)) {
            return new BloqueTexto($b['text']);
        }

        if ($tipo === 'tool_use' && is_string($b['id'] ?? null) && is_string($b['name'] ?? null) && is_array($b['input'] ?? null)) {
            return new LlamadaHerramienta($b['id'], $b['name'], $b['input']);
        }

        throw new UnexpectedValueException('Bloque de respuesta incompleto.');
    }

    /**
     * Primer tipo de bloque fuera de la lista blanca, o null si todos se conocen.
     *
     * @param  array<mixed>  $contenido
     */
    private static function tipoDesconocido(array $contenido): ?string
    {
        foreach ($contenido as $b) {
            $tipo = is_array($b) ? ($b['type'] ?? null) : null;
            if (! in_array($tipo, ['text', 'tool_use', ...self::TIPOS_OPACOS], true)) {
                return is_string($tipo) ? $tipo : 'sin_tipo';
            }
        }

        return null;
    }

    private static function sano(mixed $valor, string $patron): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        return preg_match($patron, $valor) === 1 ? $valor : 'no_valido';
    }

    private static function entero(mixed $valor): ?int
    {
        return is_int($valor) ? $valor : null;
    }
}
