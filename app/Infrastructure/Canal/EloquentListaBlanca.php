<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal;

use App\Application\Canal\Canal;
use App\Application\Canal\ListaBlanca;
use App\Models\IdentidadCanal;

final class EloquentListaBlanca implements ListaBlanca
{
    public function usuarioAutorizado(Canal $canal, string $identidad): ?int
    {
        $userId = IdentidadCanal::query()
            ->where('canal', $canal->value)
            ->where('identidad', $identidad)
            ->value('user_id');

        return $userId === null ? null : (int) $userId;
    }
}
