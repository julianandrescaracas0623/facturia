<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Infrastructure\Canal\Telegram\NormalizadorTelegram;
use App\Infrastructure\Canal\Telegram\VerificadorSecreto;
use App\Jobs\ProcesarMensajeJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Webhook de Telegram. Responde rápido y encola (RF-11.12); nunca registra el
 * cuerpo de la actualización.
 */
final class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        VerificadorSecreto $verificador,
        NormalizadorTelegram $normalizador,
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
        $tipoChat = data_get($update, 'message.chat.type');
        if ($tipoChat !== null && $tipoChat !== 'private') {
            return $this->aceptado();
        }

        // RF-11.11: un update_id ya visto no se procesa de nuevo.
        $updateId = $update['update_id'] ?? null;
        if (! is_int($updateId)) {
            return $this->aceptado();
        }
        $primeraVez = Cache::add(
            "canal:telegram:update:{$updateId}",
            true,
            (int) config('canal.deduplicacion_ttl_s', 86400),
        );
        if (! $primeraVez) {
            return $this->aceptado();
        }

        // RF-17.4 / RF-11.12: se encola el mensaje normalizado, no el update crudo.
        $mensaje = $normalizador->normalizar($update);
        if ($mensaje !== null) {
            ProcesarMensajeJob::dispatch($mensaje);
        }

        return $this->aceptado();
    }

    private function aceptado(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
