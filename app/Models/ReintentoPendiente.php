<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * Botón "Reintentar" pendiente (ADR 0011). Solo el hash del token; la
 * pregunta ya filtrada va cifrada con APP_KEY. Se purga cuando lleva vencido
 * más de `canal.reintento.vigencia_min` minutos.
 *
 * @property string $canal
 * @property string $identidad
 * @property string $token_hash
 * @property string $pregunta
 * @property Carbon $expira_en
 * @property Carbon|null $usado_en
 * @property string|null $pulsacion_id
 * @property Carbon|null $anulado_en
 */
class ReintentoPendiente extends Model
{
    use Prunable;

    protected $table = 'reintentos_pendientes';

    /** @var list<string> */
    protected $hidden = ['pregunta', 'token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pregunta' => 'encrypted',
            'expira_en' => 'datetime',
            'usado_en' => 'datetime',
            'anulado_en' => 'datetime',
        ];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $vigencia = max(1, (int) config('canal.reintento.vigencia_min', 10));

        return static::query()->where('expira_en', '<=', now()->subMinutes($vigencia));
    }
}
