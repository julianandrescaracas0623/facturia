<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * Intercambio del historial del agente (ADR 0010 punto 7). Pregunta y
 * respuesta cifradas en reposo con APP_KEY (RF-06.13); se purgan al superar
 * `agente.historial.vigencia_min` (RF-06.14).
 *
 * @property string $canal
 * @property string $identidad
 * @property string $id_mensaje
 * @property string $pregunta
 * @property string $respuesta
 * @property Carbon|null $entregada_en
 * @property Carbon $created_at
 */
class TurnoConversacion extends Model
{
    use Prunable;

    protected $table = 'turnos_conversacion';

    /** @var list<string> */
    protected $fillable = ['canal', 'identidad', 'id_mensaje', 'pregunta', 'respuesta', 'entregada_en', 'created_at'];

    /** @var list<string> */
    protected $hidden = ['pregunta', 'respuesta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pregunta' => 'encrypted',
            'respuesta' => 'encrypted',
            'entregada_en' => 'datetime',
        ];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $vigencia = max(1, (int) config('agente.historial.vigencia_min', 60));

        return static::query()->where('created_at', '<=', now()->subMinutes($vigencia));
    }
}
