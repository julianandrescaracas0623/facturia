<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal\Telegram;

use App\Application\Canal\ArchivoDeclarado;
use App\Application\Canal\Boton;
use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use App\Application\Canal\TipoMensaje;

/**
 * Traduce un `update` de la Bot API a MensajeEntrante (RF-17.4).
 *
 * Solo `message` de chats privados y de personas, con `message_id`: ediciones,
 * canales, bots y demás tipos de actualización devuelven null. Las pulsaciones
 * de botón (`callback_query`) van por `normalizarPulsacion` (RF-11.16).
 */
final class NormalizadorTelegram
{
    private const MAX_ID_PULSACION = 128;

    /**
     * RF-11.16: solo pulsaciones del propio chat privado (`from.id` = `chat.id`),
     * de personas, sobre un mensaje accesible y con `data` en el formato del
     * token opaco. Botones de mensajes inline y de juegos se descartan.
     *
     * @param  array<string, mixed>  $update
     */
    public function normalizarPulsacion(array $update): ?PulsacionBoton
    {
        $pulsacion = $update['callback_query'] ?? null;
        if (! is_array($pulsacion)) {
            return null;
        }

        if (array_key_exists('inline_message_id', $pulsacion) || array_key_exists('game_short_name', $pulsacion)) {
            return null;
        }

        $id = $pulsacion['id'] ?? null;
        if (! is_string($id) || $id === '' || strlen($id) > self::MAX_ID_PULSACION) {
            return null;
        }

        $de = $pulsacion['from'] ?? null;
        if (! is_array($de) || ($de['is_bot'] ?? true) !== false || ! is_int($de['id'] ?? null)) {
            return null;
        }

        $mensaje = $pulsacion['message'] ?? null;
        if (! is_array($mensaje) || ! is_int($mensaje['date'] ?? null) || $mensaje['date'] <= 0) {
            return null;
        }

        $chat = $mensaje['chat'] ?? null;
        if (! is_array($chat) || ($chat['type'] ?? null) !== 'private' || ($chat['id'] ?? null) !== $de['id']) {
            return null;
        }

        $token = $pulsacion['data'] ?? null;
        if (! is_string($token) || ! Boton::tokenValido($token)) {
            return null;
        }

        return new PulsacionBoton(
            canal: Canal::Telegram,
            identidad: (string) $chat['id'],
            token: $token,
            idPulsacion: $id,
        );
    }

    /** @param  array<string, mixed>  $update */
    public function normalizar(array $update): ?MensajeEntrante
    {
        $mensaje = $update['message'] ?? null;
        if (! is_array($mensaje)) {
            return null;
        }

        $chat = $mensaje['chat'] ?? null;
        if (! is_array($chat) || ($chat['type'] ?? null) !== 'private' || ! isset($chat['id'])) {
            return null;
        }

        if (($mensaje['from']['is_bot'] ?? false) === true) {
            return null;
        }

        // Sin message_id no hay idempotencia por mensaje (RF-06.11): se descarta.
        $idMensaje = $mensaje['message_id'] ?? null;
        if (! is_int($idMensaje) && ! (is_string($idMensaje) && $idMensaje !== '')) {
            return null;
        }

        [$tipo, $archivo, $referencia] = $this->clasificar($mensaje);

        return new MensajeEntrante(
            canal: Canal::Telegram,
            identidad: (string) $chat['id'],
            tipo: $tipo,
            texto: $this->texto($mensaje),
            archivo: $archivo,
            referencia: $referencia,
            idMensaje: (string) $idMensaje,
        );
    }

    /**
     * @param  array<string, mixed>  $m
     * @return array{TipoMensaje, ?ArchivoDeclarado, ?ReferenciaArchivo}
     */
    private function clasificar(array $m): array
    {
        if (isset($m['text'])) {
            return [TipoMensaje::Texto, null, null];
        }

        if (is_array($m['voice'] ?? null)) {
            $v = $m['voice'];

            return [TipoMensaje::Voz, new ArchivoDeclarado(
                tipoMime: $this->cadena($v['mime_type'] ?? null),
                tamanoBytes: $this->entero($v['file_size'] ?? null),
                duracionSegundos: $this->entero($v['duration'] ?? null),
            ), $this->referencia($v)];
        }

        if (is_array($m['photo'] ?? null) && $m['photo'] !== []) {
            $f = $this->mayorVariante($m['photo']);

            return [TipoMensaje::Foto, new ArchivoDeclarado(
                tamanoBytes: $this->entero($f['file_size'] ?? null),
                ancho: $this->entero($f['width'] ?? null),
                alto: $this->entero($f['height'] ?? null),
            ), $this->referencia($f)];
        }

        // Telegram envía `animation` y `document` a la vez en los GIF: se mira antes.
        if (isset($m['animation'])) {
            return [TipoMensaje::NoSoportado, null, null];
        }

        if (is_array($m['document'] ?? null)) {
            $d = $m['document'];

            return [TipoMensaje::Documento, new ArchivoDeclarado(
                nombre: $this->cadena($d['file_name'] ?? null),
                tipoMime: $this->cadena($d['mime_type'] ?? null),
                tamanoBytes: $this->entero($d['file_size'] ?? null),
            ), $this->referencia($d)];
        }

        return [TipoMensaje::NoSoportado, null, null];
    }

    /** @param  array<string, mixed>  $m */
    private function texto(array $m): ?string
    {
        return $this->cadena($m['text'] ?? $m['caption'] ?? null);
    }

    /**
     * @param  array<int, mixed>  $variantes
     * @return array<string, mixed>
     */
    private function mayorVariante(array $variantes): array
    {
        $variantes = array_values(array_filter($variantes, 'is_array'));
        usort($variantes, fn (array $a, array $b) => $this->area($b) <=> $this->area($a));

        return $variantes[0] ?? [];
    }

    /** @param  array<string, mixed>  $f */
    private function area(array $f): int
    {
        return ($this->entero($f['width'] ?? null) ?? 0) * ($this->entero($f['height'] ?? null) ?? 0);
    }

    /** @param  array<string, mixed>  $archivo */
    private function referencia(array $archivo): ?ReferenciaArchivo
    {
        $id = $archivo['file_id'] ?? null;

        return is_string($id) && $id !== '' ? new ReferenciaArchivo($id) : null;
    }

    private function cadena(mixed $valor): ?string
    {
        return is_string($valor) ? $valor : null;
    }

    private function entero(mixed $valor): ?int
    {
        return is_int($valor) ? $valor : null;
    }
}
