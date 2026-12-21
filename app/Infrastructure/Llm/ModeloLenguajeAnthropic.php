<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\ModeloNoDisponible;
use App\Application\Agente\Modelo\RespuestaModelo;
use App\Application\Agente\Modelo\SolicitudModelo;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Adaptador del puerto ModeloLenguaje sobre el SDK oficial de Anthropic
 * (ADR 0010 punto 11). Una llamada sin streaming por `responder()`; los
 * reintentos son los del SDK (nunca un bucle propio).
 *
 * Usa el servicio `raw` para leer el cuerpo de respuesta tal cual: el mapeo
 * se hace por el campo `type` del cable (TraductorAnthropic).
 *
 * Todo error termina en ModeloNoDisponible::porFallo() **sin encadenar**: el
 * mensaje y la respuesta de las excepciones del SDK pueden traer partes de la
 * solicitud. Se registra una línea por llamada, solo con metadatos.
 */
final class ModeloLenguajeAnthropic implements ModeloLenguaje
{
    public function __construct(
        private readonly Client $cliente,
        private readonly ParametrosAnthropic $parametros,
        private readonly LoggerInterface $registro,
    ) {}

    public function responder(SolicitudModelo $solicitud): RespuestaModelo
    {
        $inicio = hrtime(true);

        try {
            $respuesta = $this->cliente->beta->messages->raw->create(
                TraductorAnthropic::parametros($solicitud, $this->parametros),
            );

            $cuerpo = json_decode((string) $respuesta->getBody(), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($cuerpo)) {
                throw new UnexpectedValueException('Respuesta no es un objeto.');
            }

            $resultado = TraductorAnthropic::respuesta($cuerpo);
        } catch (Throwable $e) {
            $this->registro->warning('Anthropic: llamada fallida', [
                'modelo_pedido' => $this->parametros->modelo,
                ...self::error($e),
                'duracion_ms' => self::milisegundos($inicio),
            ]);

            throw ModeloNoDisponible::porFallo();
        }

        $this->registro->info('Anthropic: llamada', [
            'modelo_pedido' => $this->parametros->modelo,
            ...TraductorAnthropic::metadatos($cuerpo),
            'duracion_ms' => self::milisegundos($inicio),
        ]);

        return $resultado;
    }

    /**
     * Solo clase corta, estado HTTP y tipo de error del API: nunca el mensaje.
     *
     * @return array<string, mixed>
     */
    private static function error(Throwable $e): array
    {
        $datos = ['error' => class_basename($e)];

        if ($e instanceof APIStatusException) {
            $datos['estado_http'] = $e->status;
            try {
                $tipo = $e->getType();
            } catch (Throwable) {
                $tipo = null;
            }
            if (is_string($tipo) && preg_match('/^[a-z_]{1,40}$/', $tipo) === 1) {
                $datos['tipo_error'] = $tipo;
            }
        }

        return $datos;
    }

    private static function milisegundos(int|float $inicio): int
    {
        return (int) round((hrtime(true) - $inicio) / 1e6);
    }
}
