<?php

namespace Tests\Support;

use GuzzleHttp\Psr7\Response;
use stdClass;

/**
 * Respuestas JSON ficticias con la forma del API de mensajes de Anthropic
 * (sin red, sin datos reales; ids y firmas con forma evidente de prueba).
 */
final class RespuestasAnthropic
{
    public const KEY = 'sk-ant-prueba-NO-REAL';

    public const FIRMA = 'FIRMA-PRUEBA-1';

    public const CUERPO_ERROR = 'CUERPO-DE-ERROR-DEL-FIXTURE';

    /**
     * @param  list<array<string, mixed>>  $contenido
     * @param  array<string, mixed>  $extra  sobreescribe campos de primer nivel
     */
    public static function mensaje(array $contenido, ?string $stopReason = 'end_turn', array $extra = []): Response
    {
        $cuerpo = array_merge([
            'id' => 'msg_prueba_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $contenido,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'stop_details' => null,
            'usage' => [
                'input_tokens' => 111,
                'output_tokens' => 222,
                'cache_creation_input_tokens' => 333,
                'cache_read_input_tokens' => 444,
            ],
        ], $extra);

        return new Response(200, ['content-type' => 'application/json'], json_encode($cuerpo, JSON_THROW_ON_ERROR));
    }

    public static function fin(string $texto = 'Respuesta final de prueba.'): Response
    {
        return self::mensaje([self::texto($texto)]);
    }

    /** @return array<string, mixed> */
    public static function texto(string $texto): array
    {
        return ['type' => 'text', 'text' => $texto];
    }

    /** @return array<string, mixed> */
    public static function thinking(string $firma = self::FIRMA): array
    {
        return ['type' => 'thinking', 'thinking' => '', 'signature' => $firma];
    }

    /** @return array<string, mixed> */
    public static function redactedThinking(): array
    {
        return ['type' => 'redacted_thinking', 'data' => 'DATOS-OPACOS-PRUEBA'];
    }

    /** @return array<string, mixed> */
    public static function bloqueFallback(): array
    {
        return [
            'type' => 'fallback',
            'from' => ['model' => 'claude-opus-5-5'],
            'to' => ['model' => 'claude-respaldo-prueba'],
            'trigger' => ['type' => 'refusal', 'category' => 'bio'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $entrada  null o [] → objeto vacío `{}`
     * @return array<string, mixed>
     */
    public static function usoHerramienta(string $nombre, ?array $entrada = null, string $id = 'toolu_prueba_1'): array
    {
        return [
            'type' => 'tool_use',
            'id' => $id,
            'name' => $nombre,
            'input' => $entrada === null || $entrada === [] ? new stdClass : $entrada,
        ];
    }

    /** Turno intermedio típico de Opus 5.5: razonamiento firmado + llamada a herramienta. */
    public static function conHerramienta(string $nombre = 'pendientes_por_facturar', ?array $entrada = null): Response
    {
        return self::mensaje([self::thinking(), self::usoHerramienta($nombre, $entrada)], 'tool_use');
    }

    public static function error(int $estado): Response
    {
        return new Response($estado, ['content-type' => 'application/json'], json_encode([
            'type' => 'error',
            'error' => ['type' => 'api_error', 'message' => self::CUERPO_ERROR],
            'request_id' => 'req_prueba_NO_REAL',
        ], JSON_THROW_ON_ERROR));
    }
}
