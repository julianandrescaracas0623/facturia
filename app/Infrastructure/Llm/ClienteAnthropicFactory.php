<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use Anthropic\Client;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Crea el cliente del SDK de Anthropic (ADR 0010 11.1, 11.2, 11.7, 11.8 y 11.8 bis).
 *
 * - Key siempre explícita: con `apiKey` el SDK no lee ANTHROPIC_API_KEY,
 *   ANTHROPIC_AUTH_TOKEN ni perfiles `ant` del entorno.
 * - URL base explícita: ANTHROPIC_BASE_URL no puede desviar la key a otro host.
 * - Sin OpenTelemetry del SDK: sus variables de entorno podrían agregar el
 *   contenido de solicitudes y respuestas a las trazas.
 * - Tiempos en el cliente Guzzle (`timeout`/`connect_timeout`, por intento):
 *   con un `transporter` propio el SDK no acepta `timeout`.
 * - `http_errors = false`: el SDK necesita la respuesta 4xx/5xx para decidir
 *   reintentos y lanzar su excepción tipada.
 * - Middlewares propios (envuelven también el stack de las pruebas):
 *   lista blanca de cabeceras de salida (descarta lo que inyecte
 *   ANTHROPIC_CUSTOM_HEADERS), 3xx → RedireccionRechazada (el SDK seguiría la
 *   redirección por su cuenta) y sin `retry-after`/`retry-after-ms` (el SDK
 *   los obedece sin tope); la espera entre intentos la acota `maxRetryDelay`.
 * - Sin middleware de log en Guzzle.
 *
 * `$stack` solo lo pasan las pruebas (MockHandler, sin red).
 */
final class ClienteAnthropicFactory
{
    public const URL_BASE = 'https://api.anthropic.com';

    /** Espera máxima entre intentos del SDK (s); entra en la invariante de tiempos (ADR 0010 11.7). */
    public const ESPERA_MAX_REINTENTO_S = 2.0;

    /** Cabeceras que el SDK 1.23 envía y que el API necesita; `x-stainless-*` aparte. */
    private const CABECERAS_PERMITIDAS = [
        'authorization', 'anthropic-version', 'anthropic-beta', 'content-type', 'content-length',
        'accept', 'user-agent', 'host', 'idempotency-key',
    ];

    public function __construct(private readonly ?HandlerStack $stack = null) {}

    public function crear(#[\SensitiveParameter] string $apiKey, ParametrosAnthropic $parametros): Client
    {
        // Envoltura nueva por cliente: no muta el stack inyectado.
        $stack = new HandlerStack($this->stack ?? HandlerStack::create());
        $stack->push(Middleware::mapRequest(self::filtrarCabeceras(...)), 'facturia_cabeceras');
        $stack->push(self::filtrarRespuestas(), 'facturia_respuestas');

        $http = new Guzzle([
            'handler' => $stack,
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
                'maxRetryDelay' => self::ESPERA_MAX_REINTENTO_S,
            ],
            openTelemetry: false,
        );
    }

    private static function filtrarCabeceras(RequestInterface $solicitud): RequestInterface
    {
        foreach (array_keys($solicitud->getHeaders()) as $nombre) {
            $clave = strtolower((string) $nombre);

            if ($clave === 'anthropic-beta') {
                $betas = array_map('trim', explode(',', $solicitud->getHeaderLine($nombre)));
                $solicitud = in_array(TraductorAnthropic::BETA_FALLBACK, $betas, true)
                    ? $solicitud->withHeader($nombre, TraductorAnthropic::BETA_FALLBACK)
                    : $solicitud->withoutHeader($nombre);

                continue;
            }

            if (! in_array($clave, self::CABECERAS_PERMITIDAS, true) && ! str_starts_with($clave, 'x-stainless-')) {
                $solicitud = $solicitud->withoutHeader($nombre);
            }
        }

        return $solicitud;
    }

    private static function filtrarRespuestas(): callable
    {
        return static fn (callable $siguiente) => static fn (RequestInterface $solicitud, array $opciones) => $siguiente($solicitud, $opciones)->then(
            static function (ResponseInterface $respuesta): ResponseInterface {
                $estado = $respuesta->getStatusCode();
                if ($estado >= 300 && $estado < 400) {
                    throw new RedireccionRechazada($estado);
                }

                return $respuesta->withoutHeader('retry-after')->withoutHeader('retry-after-ms');
            },
        );
    }
}
