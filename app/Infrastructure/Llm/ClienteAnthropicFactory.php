<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use Anthropic\Client;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\HandlerStack;

/**
 * Crea el cliente del SDK de Anthropic (ADR 0010 11.1, 11.2, 11.7 y 11.8).
 *
 * - Key siempre explícita: con `apiKey` el SDK no lee ANTHROPIC_API_KEY,
 *   ANTHROPIC_AUTH_TOKEN ni perfiles `ant` del entorno.
 * - URL base explícita: ANTHROPIC_BASE_URL no puede desviar la key a otro host.
 * - Sin OpenTelemetry del SDK: sus variables de entorno podrían agregar el
 *   contenido de solicitudes y respuestas a las trazas.
 * - Tiempos en el cliente Guzzle (`timeout`/`connect_timeout`, por intento):
 *   con un `transporter` propio el SDK no acepta `timeout`.
 * - `http_errors = false`: el SDK necesita la respuesta 4xx/5xx para decidir
 *   reintentos y lanzar su excepción tipada. Redirecciones las sigue el SDK.
 * - Sin middleware de log en Guzzle.
 *
 * `$stack` solo lo pasan las pruebas (MockHandler, sin red).
 */
final class ClienteAnthropicFactory
{
    public const URL_BASE = 'https://api.anthropic.com';

    public function __construct(private readonly ?HandlerStack $stack = null) {}

    public function crear(#[\SensitiveParameter] string $apiKey, ParametrosAnthropic $parametros): Client
    {
        $http = new Guzzle([
            'handler' => $this->stack ?? HandlerStack::create(),
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => $parametros->timeoutS,
            'connect_timeout' => $parametros->connectTimeoutS,
        ]);

        return new Client(
            apiKey: $apiKey,
            baseUrl: self::URL_BASE,
            requestOptions: [
                'transporter' => $http,
                'maxRetries' => $parametros->maxReintentos,
            ],
            openTelemetry: false,
        );
    }
}
