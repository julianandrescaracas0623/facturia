<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use InvalidArgumentException;

/**
 * Parámetros fijos de la solicitud a Anthropic (ADR 0010 11.3 y 11.7), armados
 * desde `agente.anthropic.*`. Valida al construir: una configuración inválida
 * falla al resolver (falla cerrado), nunca como un 400 del proveedor en cada
 * mensaje. La API key no vive aquí: va directo a ClienteAnthropicFactory.
 */
final readonly class ParametrosAnthropic
{
    /** Niveles de esfuerzo admitidos por config (lista cerrada, ADR 0010 11.4). */
    public const ESFUERZOS = ['low', 'medium', 'high'];

    public function __construct(
        public string $modelo,
        public int $maxTokens,
        public string $esfuerzo,
        public int $timeoutS,
        public int $connectTimeoutS,
        public int $maxReintentos,
        public bool $fallbackServidor,
    ) {
        if (trim($modelo) === '') {
            throw new InvalidArgumentException('agente.anthropic.modelo no puede estar vacío.');
        }
        if ($maxTokens <= 0) {
            throw new InvalidArgumentException('agente.anthropic.max_tokens debe ser mayor que cero.');
        }
        if (! in_array($esfuerzo, self::ESFUERZOS, true)) {
            throw new InvalidArgumentException('agente.anthropic.esfuerzo debe ser low, medium o high.');
        }
        if ($timeoutS <= 0 || $connectTimeoutS <= 0) {
            throw new InvalidArgumentException('Los tiempos de agente.anthropic deben ser mayores que cero.');
        }
        if ($maxReintentos < 0) {
            throw new InvalidArgumentException('agente.anthropic.max_reintentos no puede ser negativo.');
        }
    }

    /** @param  array<string, mixed>  $config  `agente.anthropic` */
    public static function desdeConfig(array $config): self
    {
        return new self(
            modelo: (string) ($config['modelo'] ?? ''),
            maxTokens: (int) ($config['max_tokens'] ?? 0),
            esfuerzo: (string) ($config['esfuerzo'] ?? ''),
            timeoutS: (int) ($config['timeout_s'] ?? 0),
            connectTimeoutS: (int) ($config['connect_timeout_s'] ?? 0),
            maxReintentos: (int) ($config['max_reintentos'] ?? 0),
            fallbackServidor: (bool) ($config['fallback_servidor'] ?? false),
        );
    }
}
