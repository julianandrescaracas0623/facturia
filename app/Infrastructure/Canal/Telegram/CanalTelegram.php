<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal\Telegram;

use App\Application\Canal\Boton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\CanalNoDisponible;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Adaptador de la Bot API de Telegram (ADR 0005, ADR 0009).
 *
 * Toda URL de la Bot API contiene el token, así que ningún error del cliente
 * HTTP sale de aquí: se reemplaza por CanalNoDisponible genérica, sin encadenar
 * la causa (RF-11.10). La URL base es constante para que el token no pueda
 * redirigirse a otro host por configuración.
 */
final class CanalTelegram implements CanalMensajeria
{
    private const URL_BASE = 'https://api.telegram.org';

    private const TIMEOUT_S = 15;

    private const TIMEOUT_DESCARGA_S = 60;

    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        private readonly HttpFactory $http,
    ) {}

    public function canal(): Canal
    {
        return Canal::Telegram;
    }

    public function enviarTexto(string $identidad, string $texto): void
    {
        $this->llamar('sendMessage', [
            'chat_id' => $identidad,
            'text' => $texto,
        ]);
    }

    /** ADR 0011: un botón por fila; `callback_data` lleva solo el token opaco. */
    public function enviarTextoConBotones(string $identidad, string $texto, Boton ...$botones): void
    {
        $parametros = ['chat_id' => $identidad, 'text' => $texto];
        if ($botones !== []) {
            $parametros['reply_markup'] = [
                'inline_keyboard' => array_map(
                    fn (Boton $b) => [['text' => $b->etiqueta, 'callback_data' => $b->token]],
                    array_values($botones),
                ),
            ];
        }

        $this->llamar('sendMessage', $parametros);
    }

    /** `answerCallbackQuery` sin texto: solo quita el indicador de espera. */
    public function acusarPulsacion(PulsacionBoton $pulsacion): void
    {
        $this->llamar('answerCallbackQuery', ['callback_query_id' => $pulsacion->idPulsacion]);
    }

    public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void
    {
        try {
            $ok = $this->descargarSinSanear($referencia, $rutaDestino);
        } catch (Throwable) {
            $ok = false;
        }

        if (! $ok) {
            if (is_file($rutaDestino)) {
                @unlink($rutaDestino);
            }

            throw CanalNoDisponible::alDescargar();
        }
    }

    /**
     * Registra el webhook (comando facturia:telegram:webhook). No es parte del
     * puerto: es configuración del adaptador.
     *
     * @param  list<string>  $actualizacionesPermitidas
     */
    public function registrarWebhook(
        string $url,
        #[\SensitiveParameter] string $secreto,
        array $actualizacionesPermitidas,
    ): void {
        try {
            $respuesta = $this->cliente()->post($this->metodo('setWebhook'), [
                'url' => $url,
                'secret_token' => $secreto,
                'allowed_updates' => $actualizacionesPermitidas,
                'drop_pending_updates' => true,
            ]);
            $ok = $this->exitosa($respuesta);
        } catch (Throwable) {
            $ok = false;
        }

        if (! $ok) {
            throw CanalNoDisponible::alConfigurar();
        }
    }

    /**
     * Llamada saneada a la Bot API: cualquier error sale como CanalNoDisponible
     * genérica, sin la causa (RF-11.10).
     *
     * @param  array<string, mixed>  $parametros
     */
    private function llamar(string $metodo, array $parametros): void
    {
        try {
            $ok = $this->exitosa($this->cliente()->post($this->metodo($metodo), $parametros));
        } catch (Throwable) {
            $ok = false;
        }

        if (! $ok) {
            throw CanalNoDisponible::alEnviar();
        }
    }

    private function descargarSinSanear(ReferenciaArchivo $referencia, string $rutaDestino): bool
    {
        $info = $this->cliente()->get($this->metodo('getFile'), ['file_id' => $referencia->valor]);
        if (! $this->exitosa($info)) {
            return false;
        }

        $rutaArchivo = $info->json('result.file_path');
        if (! is_string($rutaArchivo) || $rutaArchivo === '' || str_contains($rutaArchivo, '..')) {
            return false;
        }

        $archivo = $this->cliente()
            ->timeout(self::TIMEOUT_DESCARGA_S)
            ->withOptions(['stream' => true])
            ->get(self::URL_BASE.'/file/bot'.$this->token.'/'.ltrim($rutaArchivo, '/'));
        if (! $archivo->successful()) {
            return false;
        }

        $destino = fopen($rutaDestino, 'wb');
        if ($destino === false) {
            return false;
        }

        try {
            $cuerpo = $archivo->toPsrResponse()->getBody();
            while (! $cuerpo->eof()) {
                if (fwrite($destino, $cuerpo->read(65536)) === false) {
                    return false;
                }
            }
        } finally {
            fclose($destino);
        }

        return true;
    }

    private function cliente(): PendingRequest
    {
        // Sin redirecciones: una respuesta 3xx no lleva el token a otro host (M-2).
        return $this->http->timeout(self::TIMEOUT_S)->withoutRedirecting()->acceptJson()->asJson();
    }

    private function metodo(string $nombre): string
    {
        return self::URL_BASE.'/bot'.$this->token.'/'.$nombre;
    }

    private function exitosa(Response $respuesta): bool
    {
        return $respuesta->successful() && $respuesta->json('ok') === true;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['token' => '[oculto]'];
    }
}
