<?php

use App\Domain\Eps\Eps;

it('rechaza código o nombre vacío', function (string $codigo, string $nombre) {
    new Eps($codigo, $nombre);
})->with([
    'código vacío' => ['', 'Entidad A'],
    'nombre vacío' => ['EPS-A', ''],
    'ambos vacíos' => ['', ''],
])->throws(InvalidArgumentException::class);

it('reconoce que dos EPS con el mismo código son la misma', function () {
    expect((new Eps('EPS-A', 'Entidad A'))->esLaMismaQue(new Eps('EPS-A', 'Entidad A')))->toBeTrue()
        ->and((new Eps('EPS-A', 'Entidad A'))->esLaMismaQue(new Eps('EPS-B', 'Entidad B')))->toBeFalse();
});
