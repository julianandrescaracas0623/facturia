<?php

declare(strict_types=1);

namespace App\Infrastructure\Agente;

use App\Application\Agente\HistorialConversacion;
use App\Application\Agente\TurnoRegistrado;
use App\Application\Canal\Canal;
use App\Models\TurnoConversacion;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

final class EloquentHistorialConversacion implements HistorialConversacion
{
    public function buscar(Canal $canal, string $identidad, string $idMensaje): ?TurnoRegistrado
    {
        $turno = TurnoConversacion::query()
            ->where('canal', $canal->value)
            ->where('identidad', $identidad)
            ->where('id_mensaje', $idMensaje)
            ->first();

        return $turno === null ? null : self::aDto($turno);
    }

    public function recientes(Canal $canal, string $identidad, int $max, DateTimeImmutable $desde): array
    {
        if ($max < 1) {
            return [];
        }

        $turnos = TurnoConversacion::query()
            ->where('canal', $canal->value)
            ->where('identidad', $identidad)
            ->whereNotNull('entregada_en')
            ->where('created_at', '>', self::enZonaApp($desde))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($max)
            ->get();

        return array_values(array_reverse($turnos->map(self::aDto(...))->all()));
    }

    public function registrar(
        Canal $canal,
        string $identidad,
        string $idMensaje,
        string $pregunta,
        string $respuesta,
        DateTimeImmutable $creadoEn,
    ): bool {
        try {
            // Transacción propia: en PostgreSQL el choque se aísla en un savepoint
            // y no aborta una transacción externa.
            TurnoConversacion::query()->getConnection()->transaction(function () use ($canal, $identidad, $idMensaje, $pregunta, $respuesta, $creadoEn) {
                $turno = new TurnoConversacion;
                $turno->forceFill([
                    'canal' => $canal->value,
                    'identidad' => $identidad,
                    'id_mensaje' => $idMensaje,
                    'pregunta' => $pregunta,
                    'respuesta' => $respuesta,
                    'created_at' => self::enZonaApp($creadoEn),
                    'updated_at' => self::enZonaApp($creadoEn),
                ])->save();
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function marcarEntregado(Canal $canal, string $identidad, string $idMensaje, DateTimeImmutable $entregadoEn): void
    {
        TurnoConversacion::query()
            ->where('canal', $canal->value)
            ->where('identidad', $identidad)
            ->where('id_mensaje', $idMensaje)
            ->whereNull('entregada_en')
            ->update(['entregada_en' => self::enZonaApp($entregadoEn)]);
    }

    private static function aDto(TurnoConversacion $turno): TurnoRegistrado
    {
        return new TurnoRegistrado(
            $turno->pregunta,
            $turno->respuesta,
            $turno->entregada_en?->toDateTimeImmutable(),
            $turno->created_at->toDateTimeImmutable(),
        );
    }

    /** Las columnas guardan la hora en la zona de la app; los bindings no convierten. */
    private static function enZonaApp(DateTimeImmutable $momento): Carbon
    {
        return Carbon::instance($momento)->setTimezone(config('app.timezone'));
    }
}
