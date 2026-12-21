<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Application\Canal\Canal;
use App\Application\Canal\ListaBlanca;
use App\Http\Controllers\Controller;
use App\Infrastructure\Canal\Telegram\NormalizadorTelegram;
use App\Infrastructure\Canal\Telegram\VerificadorSecreto;
use App\Jobs\ProcesarMensajeJob;
use App\Jobs\ProcesarPulsacionJob;
use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Webhook de Telegram. Responde rápido y encola (RF-11.12); nunca registra el
 * cuerpo de la actualización ni los datos de un botón (`callback_query.data`).
 */
final class TelegramWebhookController extends Controller
{
    /** @param LoggerInterface $logger canal `seguridad` (contextual en CanalServiceProvider) */
    public function __construct(private readonly LoggerInterface $logger) {}

    public function __invoke(
        Request $request,
        VerificadorSecreto $verificador,
        NormalizadorTelegram $normalizador,
        ListaBlanca $listaBlanca,
        Dispatcher $bus,
    ): JsonResponse {
        // RF-17.3: si el canal activo no es Telegram, el webhook no existe.
        if (config('canal.mensajeria') !== 'telegram') {
            return response()->json([], 404);
        }

        // RF-11.1: secreto en tiempo constante; sin secreto configurado, rechaza.
        $secreto = $request->header('X-Telegram-Bot-Api-Secret-Token');
        if (! $verificador->esValido(is_string($secreto) ? $secreto : null)) {
            return response()->json([], 403);
        }

        $update = $request->json()->all();

        // RF-11.3: solo chats privados (lo demás se acepta y se descarta).
        $tipoChat = data_get($update, 'message.chat.type') ?? data_get($update, 'callback_query.message.chat.type');
        if ($tipoChat !== null && $tipoChat !== 'private') {
            return $this->aceptado();
        }

        // RF-11.11: sin update_id entero no hay deduplicación posible; se descarta.
        $updateId = $update['update_id'] ?? null;
        if (! is_int($updateId)) {
            return $this->aceptado();
        }

        // RF-17.4 / RF-11.12: se encola lo normalizado, no el update crudo.
        // RF-11.16: una pulsación inválida se descarta sin encolar.
        if (array_key_exists('callback_query', $update)) {
            $pulsacion = $normalizador->normalizarPulsacion($update);
            if ($pulsacion === null) {
                return $this->aceptado();
            }

            return $this->encolar($listaBlanca, $bus, $updateId, $pulsacion->canal, $pulsacion->identidad, 'pulsacion', fn () => new ProcesarPulsacionJob($pulsacion));
        }

        $mensaje = $normalizador->normalizar($update);
        if ($mensaje === null) {
            return $this->aceptado();
        }

        return $this->encolar($listaBlanca, $bus, $updateId, $mensaje->canal, $mensaje->identidad, $mensaje->tipo->value, fn () => new ProcesarMensajeJob($mensaje));
    }

    /**
     * Lista blanca, deduplicación por update_id y encolado.
     *
     * @param  Closure(): object  $crearJob
     */
    private function encolar(
        ListaBlanca $listaBlanca,
        Dispatcher $bus,
        int $updateId,
        Canal $canal,
        string $identidad,
        string $tipo,
        Closure $crearJob,
    ): JsonResponse {
        // RF-11.2 / RF-17.5: lista blanca antes de encolar (se repite en la
        // acción como defensa en profundidad). Sin contenido en el log.
        if ($listaBlanca->usuarioAutorizado($canal, $identidad) === null) {
            $this->logger->warning('Mensaje de identidad no autorizada descartado.', [
                'canal' => $canal->value,
                'identidad' => $identidad,
                'tipo' => $tipo,
            ]);

            return $this->aceptado();
        }

        // RF-11.11: un update_id ya visto no se procesa de nuevo.
        $claveDedupe = "canal:telegram:update:{$updateId}";
        $primeraVez = Cache::add($claveDedupe, true, (int) config('canal.deduplicacion_ttl_s', 86400));
        if (! $primeraVez) {
            return $this->aceptado();
        }

        // Si encolar falla, se olvida la marca para que el reintento de
        // Telegram (tras el 5xx) no se descarte como duplicado.
        try {
            $bus->dispatch($crearJob());
        } catch (Throwable $e) {
            Cache::forget($claveDedupe);

            throw $e;
        }

        return $this->aceptado();
    }

    private function aceptado(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
