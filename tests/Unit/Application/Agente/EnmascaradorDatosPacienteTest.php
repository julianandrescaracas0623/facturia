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
    'palabra entre indicador y número' => ['la cédula es 1.023.456.789', '456.789'],
    'documento del paciente con dos puntos' => ['documento del paciente: 1.023.456.789', '456.789'],
    'cédula del paciente con puntos' => ['cédula del paciente 52.123.456', '123.456'],
    'HC del paciente' => ['HC del paciente 1.023.456', '023.456'],
    'identificado con' => ['identificado con 1.023.456.789', '456.789'],
    'cc con espacios y palabra' => ['la cc es 52 123 456', '123 456'],
    'ID pegado' => ['paciente ID1234567890', '1234567890'],
    'CC pegado' => ['CC1234567890', '1234567890'],
    'I.D. con puntos' => ['I.D. 52.123.456', '123.456'],
    'pasaporte alfanumérico' => ['pasaporte AB123456', 'AB123456'],
    'tarjeta de identidad' => ['tarjeta de identidad 1.002.003.004', '003.004'],
    'agrupación de miles sin indicador' => ['revisa a 1.023.456.789 hoy', '456.789'],
    'lista corta tras indicador' => ['HC 44556 y 77889', '77889'],
    'miles con coma tras indicador' => ['doc 1,023,456,789', '456,789'],
    'cc con miles con coma' => ['cc: 1,023,456', '023,456'],
    'miles con coma sin indicador' => ['revisa a 1,023,456,789 hoy', '456,789'],
]);

it('RF-16.15 tapa todos los números de una lista tras un indicador', function () {
    $salida = (new EnmascaradorDatosPaciente)->enmascarar('cc 52123456 y 52.123.458');

    expect($salida)->not->toContain('52123456')->not->toContain('123.458')
        ->and(substr_count($salida, OCULTO))->toBe(2);
});

it('RF-16.15 no toca montos, códigos, números de factura ni fechas', function (string $texto) {
    expect((new EnmascaradorDatosPaciente)->enmascarar($texto))->toBe($texto);
})->with([
    'monto con separador' => ['$ 1.234.567'],
    'monto sin separador' => ['$1500000'],
    'código de EPS' => ['EPS001'],
    'factura con prefijo' => ['FE-1234'],
    'fecha ISO' => ['2026-12-20'],
    'número corto' => ['12345'],
    'factura alfanumérica' => ['FE100200300'],
    'monto con miles y espacio' => ['Total: $ 1.234.567.890'],
    'monto con miles sin espacio' => ['$1.234.567'],
    'monto con centavos' => ['$ 1.234.567,50'],
    'monto con miles con coma' => ['$ 1,234,567'],
    'monto con miles con coma sin espacio' => ['$1,234,567'],
    'fecha tras indicador y palabras' => ['historia clínica desde 2026-12-20'],
    'documento seguido de código de factura' => ['documento FE100200300'],
]);

it('RF-16.15 no es vulnerable a ReDoS con entradas adversas de ~4 KB', function (string $entrada) {
    $enmascarador = new EnmascaradorDatosPaciente;
    $inicio = hrtime(true);
    $salida = $enmascarador->enmascarar($entrada);
    $ms = (hrtime(true) - $inicio) / 1e6;

    expect($ms)->toBeLessThan(50.0)
        ->and($salida)->not->toBe(OCULTO); // no falló por límite de retroceso de PCRE
})->with([
    'indicadores repetidos' => [str_repeat('cc ', 1400)],
    'indicador y muchos espacios' => ['cédula'.str_repeat(' ', 4000).'x'],
    'indicador y palabras cortas' => ['documento'.str_repeat(' de', 1350)],
    'separadores de miles sin fin' => [str_repeat('1.', 2000).'x'],
    'dígitos con espacios' => ['cc '.str_repeat('1 ', 2000).'x'],
    'pasaporte y letras' => ['pasaporte '.str_repeat('A', 4000)],
]);

it('RF-11.7 conserva el número de factura permitido aunque tenga agrupación de miles', function () {
    $salida = (new EnmascaradorDatosPaciente)->enmascarar('La factura 100.200.300 está pendiente', ['100200300']);

    expect($salida)->toBe('La factura 100.200.300 está pendiente');
});

it('RF-11.7 conserva los identificadores permitidos y tapa el resto', function () {
    $salida = (new EnmascaradorDatosPaciente)->enmascarar(
        'Factura 100200300 del paciente CC 1234567890',
        ['100200300'],
    );

    expect($salida)->toContain('100200300')->not->toContain('1234567890')->toContain(OCULTO);
});
