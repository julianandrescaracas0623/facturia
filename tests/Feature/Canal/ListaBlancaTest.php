<?php

use App\Application\Canal\Canal;
use App\Application\Canal\ListaBlanca;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function altaIdentidad(string $canal, string $identidad, int $userId): void
{
    DB::table('identidades_canal')->insert([
        'canal' => $canal,
        'identidad' => $identidad,
        'user_id' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('RF-17.5 la lista blanca identifica por (canal, identidad) vinculado a un usuario', function () {
    $user = User::factory()->create();
    altaIdentidad('telegram', '900001', $user->id);
    $lista = app(ListaBlanca::class);

    expect($lista->usuarioAutorizado(Canal::Telegram, '900001'))->toBe($user->id)
        ->and($lista->usuarioAutorizado(Canal::Whatsapp, '900001'))->toBeNull()
        ->and($lista->usuarioAutorizado(Canal::Telegram, '900002'))->toBeNull();
});

it('RF-17.5 el par (canal, identidad) es único en base de datos', function () {
    $user = User::factory()->create();
    altaIdentidad('telegram', '900001', $user->id);

    expect(fn () => altaIdentidad('telegram', '900001', $user->id))->toThrow(QueryException::class);
});
