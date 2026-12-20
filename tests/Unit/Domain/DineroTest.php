<?php

use App\Domain\Compartido\Dinero;

it('suma centavos de forma exacta', function () {
    // 0.10 + 0.20 en float da 0.30000000000000004; con enteros es exacto.
    $suma = Dinero::centavos(10)->sumar(Dinero::centavos(20));

    expect($suma->centavos)->toBe(30)
        ->and($suma->esIgualA(Dinero::centavos(30)))->toBeTrue()
        ->and(Dinero::cero()->sumar($suma)->centavos)->toBe(30);
});

it('pesos(1) equivale a 100 centavos', function () {
    expect(Dinero::pesos(1)->centavos)->toBe(100)
        ->and(Dinero::pesos(1)->esIgualA(Dinero::centavos(100)))->toBeTrue()
        ->and(Dinero::pesos(1)->esIgualA(Dinero::centavos(101)))->toBeFalse();
});
