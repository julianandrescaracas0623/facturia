<?php

use App\Domain\Compartido\MotivoRangoInvalido;
use App\Domain\Compartido\RangoFechas;
use App\Domain\Compartido\RangoFechasInvalido;

function bogotaZona(): DateTimeZone
{
    return new DateTimeZone('America/Bogota');
}

it('RF-02.3 rechaza un rango con fecha inicial posterior a la final', function () {
    try {
        RangoFechas::desdeTexto('2026-12-10', '2026-12-09', bogotaZona());
        $this->fail('Debió lanzar RangoFechasInvalido.');
    } catch (RangoFechasInvalido $e) {
        expect($e->motivo)->toBe(MotivoRangoInvalido::InicioPosteriorAFin)
            ->and($e->getMessage())->not->toContain('2026-12-10')->not->toContain('2026-12-09');
    }

    // Mismo día = rango válido de un día; extremos incluidos.
    $unDia = RangoFechas::desdeTexto('2026-12-10', '2026-12-10', bogotaZona());
    expect($unDia->dias())->toBe(1)
        ->and(RangoFechas::desdeTexto('2026-12-01', '2026-12-31', bogotaZona())->dias())->toBe(31);
});

it('RF-02.5 rechaza fechas con formato inválido o inexistentes', function (string $desde, string $hasta) {
    try {
        RangoFechas::desdeTexto($desde, $hasta, bogotaZona());
        $this->fail('Debió lanzar RangoFechasInvalido.');
    } catch (RangoFechasInvalido $e) {
        expect($e->motivo)->toBe(MotivoRangoInvalido::Formato);
        // El mensaje es genérico: nunca repite la entrada.
        foreach ([$desde, $hasta] as $entrada) {
            if (trim($entrada) !== '') {
                expect($e->getMessage())->not->toContain(trim($entrada));
            }
        }
    }
})->with([
    'día inexistente' => ['2026-02-30', '2026-03-01'],
    'mes 13' => ['2026-13-01', '2026-13-02'],
    'mes 00' => ['2026-00-10', '2026-12-10'],
    'dd/mm/aaaa' => ['20/12/2026', '2026-12-31'],
    'día de un dígito' => ['2026-12-1', '2026-12-31'],
    'vacía' => ['', '2026-12-31'],
    'espacio inicial' => [' 2026-12-01', '2026-12-31'],
    'con hora' => ['2026-12-01T00:00', '2026-12-31'],
    'con signo' => ['+2026-12-01', '2026-12-31'],
    'dígitos de ancho completo' => ['２０２６-12-01', '2026-12-31'],
    'fin inválida' => ['2026-12-01', '2026-02-29'],
    'salto de línea final' => ["2026-12-01\n", '2026-12-31'],
]);

it('RF-02.5 acepta fechas de calendario válidas (bisiesto y fin de año) en la zona indicada', function () {
    $rango = RangoFechas::desdeTexto('2024-02-29', '2026-12-31', bogotaZona());

    expect($rango->desde->format('Y-m-d H:i'))->toBe('2024-02-29 00:00')
        ->and($rango->hasta->format('Y-m-d'))->toBe('2026-12-31')
        ->and($rango->desde->getTimezone()->getName())->toBe('America/Bogota');
});

it('RF-02.1 contiene los extremos incluidos y convierte el instante a la zona del rango', function () {
    $rango = RangoFechas::desdeTexto('2026-12-01', '2026-12-31', bogotaZona());

    expect($rango->contiene(new DateTimeImmutable('2026-12-01 00:00:00', bogotaZona())))->toBeTrue()
        ->and($rango->contiene(new DateTimeImmutable('2026-12-31 23:59:59', bogotaZona())))->toBeTrue()
        // 04:30 UTC del día 1 = 23:30 del 30 de noviembre en Bogotá: fuera del rango.
        ->and($rango->contiene(new DateTimeImmutable('2026-12-01 04:30:00', new DateTimeZone('UTC'))))->toBeFalse()
        // 04:30 UTC del día 1 de enero = 23:30 del 31 de diciembre en Bogotá: dentro.
        ->and($rango->contiene(new DateTimeImmutable('2027-01-01 04:30:00', new DateTimeZone('UTC'))))->toBeTrue()
        ->and($rango->contiene(new DateTimeImmutable('2027-01-01 05:00:00', new DateTimeZone('UTC'))))->toBeFalse();
});
