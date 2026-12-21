<?php

use App\Application\Agente\Privacidad\EnmascaradorDatosPaciente;

const OCULTO = '‹dato oculto›';

it('RF-16.15 enmascara documento e historia clínica en el texto del usuario', function (string $texto, string $fragmento) {
    $salida = (new EnmascaradorDatosPaciente)->enmascarar($texto);

    expect($salida)->toContain(OCULTO)->not->toContain($fragmento);
})->with([
    'CC' => ['CC 1234567890', '1234567890'],
    'c.c. con puntos' => ['c.c. 1.234.567', '234.567'],
    'cédula con guiones' => ['cédula: 52-123-456', '123-456'],
    'TI' => ['TI 1002003004', '1002003004'],
    'HC' => ['HC 445566', '445566'],
    'historia clínica' => ['historia clínica 778899', '778899'],
    'número suelto de 10 dígitos' => ['mira el 1234567890 por favor', '1234567890'],
]);

it('RF-16.15 no toca montos, códigos, números de factura ni fechas', function (string $texto) {
    expect((new EnmascaradorDatosPaciente)->enmascarar($texto))->toBe($texto);
})->with([
    'monto con separador' => ['$ 1.234.567'],
    'monto sin separador' => ['$1500000'],
    'código de EPS' => ['EPS001'],
    'factura con prefijo' => ['FE-1234'],
    'fecha ISO' => ['2026-12-20'],
    'número corto' => ['12345'],
]);

it('RF-11.7 conserva los identificadores permitidos y tapa el resto', function () {
    $salida = (new EnmascaradorDatosPaciente)->enmascarar(
        'Factura 100200300 del paciente CC 1234567890',
        ['100200300'],
    );

    expect($salida)->toContain('100200300')->not->toContain('1234567890')->toContain(OCULTO);
});
