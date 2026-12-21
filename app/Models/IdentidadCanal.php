<?php

namespace App\Models;

use Database\Factories\IdentidadCanalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada de la lista blanca del canal: par (canal, identidad) vinculado a un
 * usuario del panel (RF-17.5).
 */
class IdentidadCanal extends Model
{
    /** @use HasFactory<IdentidadCanalFactory> */
    use HasFactory;

    protected $table = 'identidades_canal';

    /** @var list<string> */
    protected $fillable = ['canal', 'identidad', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
