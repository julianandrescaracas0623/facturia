<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal;

use App\Application\Canal\Canal;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\Reintentos;
use App\Application\Canal\TipoMensaje;
use App\Models\ReintentoPendiente;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Reintentos en la tabla `reintentos_pendientes` (ADR 0011). El token sale de
 * aquí una sola vez; en BD queda solo su sha256.
 */
final readonly class EloquentReintentos implements Reintentos
{
    public function __construct(private int $vigenciaMin) {}

    public function ofrecer(Canal $canal, string $identidad, string $preguntaFiltrada, DateTimeImmutable $ahora): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        ReintentoPendiente::query()->getConnection()->transaction(function () use ($canal, $identidad, $preguntaFiltrada, $ahora, $token) {
            // Solo vale el último ofrecido a esa identidad (RF-11.14).
            $this->anular($canal, $identidad, $ahora);

            $reintento = new ReintentoPendiente;
            $reintento->forceFill([
                'canal' => $canal->value,
                'identidad' => $identidad,
                'token_hash' => hash('sha256', $token),
                'pregunta' => $preguntaFiltrada,
                'expira_en' => self::enZonaApp($ahora->modify(sprintf('+%d minutes', $this->vigenciaMin))),
                'created_at' => self::enZonaApp($ahora),
                'updated_at' => self::enZonaApp($ahora),
            ])->save();
        });

        return $token;
    }

    public function anular(Canal $canal, string $identidad, DateTimeImmutable $ahora): void
    {
        ReintentoPendiente::query()
            ->where('canal', $canal->value)
            ->where('identidad', $identidad)
            ->whereNull('usado_en')
            ->whereNull('anulado_en')
            ->update(['anulado_en' => self::enZonaApp($ahora), 'updated_at' => self::enZonaApp($ahora)]);
    }

    public function consumir(PulsacionBoton $pulsacion, DateTimeImmutable $ahora): ?MensajeEntrante
    {
        $hash = hash('sha256', $pulsacion->token);
        $momento = self::enZonaApp($ahora);

        // Actualización condicional atómica: una sola pulsación gana (RF-11.14, RF-11.15).
        $this->delPar($pulsacion, $hash)
            ->whereNull('usado_en')
            ->whereNull('anulado_en')
            ->where('expira_en', '>', $momento)
            ->update(['usado_en' => $momento, 'pulsacion_id' => $pulsacion->idPulsacion, 'updated_at' => $momento]);

        // Ganó esta pulsación ahora o en una ejecución anterior del mismo job.
        $reintento = $this->delPar($pulsacion, $hash)
            ->whereNotNull('usado_en')
            ->where('pulsacion_id', $pulsacion->idPulsacion)
            ->first();

        if ($reintento === null) {
            return null;
        }

        return new MensajeEntrante(
            canal: $pulsacion->canal,
            identidad: $pulsacion->identidad,
            tipo: TipoMensaje::Texto,
            texto: $reintento->pregunta,
            archivo: null,
            referencia: null,
            idMensaje: 'reintento:'.substr($hash, 0, 32),
        );
    }

    /** @return Builder<ReintentoPendiente> */
    private function delPar(PulsacionBoton $pulsacion, string $hash)
    {
        return ReintentoPendiente::query()
            ->where('token_hash', $hash)
            ->where('canal', $pulsacion->canal->value)
            ->where('identidad', $pulsacion->identidad);
    }

    /** Las columnas guardan la hora en la zona de la app; los bindings no convierten. */
    private static function enZonaApp(DateTimeImmutable $momento): Carbon
    {
        return Carbon::instance($momento)->setTimezone(config('app.timezone'));
    }
}
