<?php

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\ArchivoDeclarado;
use App\Application\Canal\Canal;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\ReferenciaArchivo;
use App\Application\Canal\Respondedor;
use App\Application\Canal\TipoMensaje;
use App\Infrastructure\Canal\CanalEnMemoria;
use Psr\Log\AbstractLogger;

/** Lista blanca doble: autoriza por el par (canal, identidad). */
function listaBlanca(array $pares): ListaBlanca
{
    return new class($pares) implements ListaBlanca
    {
        public function __construct(private array $pares) {}

        public function usuarioAutorizado(Canal $canal, string $identidad): ?int
        {
            return in_array([$canal->value, $identidad], $this->pares, true) ? 1 : null;
        }
    };
}

function respondedorEspia(): object
{
    return new class implements Respondedor
    {
        /** @var list<MensajeEntrante> */
        public array $recibidos = [];

        public function responder(MensajeEntrante $mensaje): string
        {
            $this->recibidos[] = $mensaje;

            return 'respuesta fija';
        }
    };
}

function loggerEspia(): object
{
    return new class extends AbstractLogger
    {
        public array $registros = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->registros[] = $message.' '.json_encode($context);
        }
    };
}

function mensaje(
    TipoMensaje $tipo = TipoMensaje::Texto,
    string $identidad = '900001',
    ?string $texto = 'consulta secreta de prueba',
    ?string $nombre = null,
    Canal $canal = Canal::Telegram,
): MensajeEntrante {
    $conArchivo = $tipo !== TipoMensaje::Texto;

    return new MensajeEntrante(
        canal: $canal,
        identidad: $identidad,
        tipo: $tipo,
        texto: $texto,
        archivo: $conArchivo ? new ArchivoDeclarado(nombre: $nombre, tipoMime: null, tamanoBytes: 1000, duracionSegundos: null, ancho: null, alto: null) : null,
        referencia: $conArchivo ? new ReferenciaArchivo('REF-OPACA-1') : null,
        idMensaje: '1',
    );
}

function accion(array $autorizados, ?CanalEnMemoria &$canal = null, ?object &$respondedor = null, ?object &$logger = null): ProcesarMensajeEntrante
{
    $canal = new CanalEnMemoria(Canal::Telegram);
    $respondedor = respondedorEspia();
    $logger = loggerEspia();

    return new ProcesarMensajeEntrante(
        listaBlanca: listaBlanca($autorizados),
        canal: $canal,
        respondedor: $respondedor,
        logger: $logger,
    );
}

it('RF-11.2 descarta el mensaje fuera de la lista blanca y registra el intento sin contenido', function () {
    $accion = accion([['telegram', '111111']], $canal, $respondedor, $logger);

    $accion(mensaje(texto: 'consulta secreta de prueba', identidad: '900001'));

    expect($canal->enviados())->toBe([])
        ->and($canal->descargas())->toBe([])
        ->and($logger->registros)->not->toBeEmpty();
    $log = implode("\n", $logger->registros);
    expect($log)->toContain('telegram')->toContain('900001')->toContain('texto')
        ->not->toContain('consulta secreta de prueba');
});

it('RF-11.2 no registra el pie de un archivo de un extraño', function () {
    $accion = accion([], $canal, $respondedor, $logger);

    $accion(mensaje(TipoMensaje::Documento, texto: 'pie confidencial', nombre: 'a.pdf'));

    expect(implode("\n", $logger->registros))->not->toContain('pie confidencial');
});

it('RF-00.3 no invoca al respondedor para una identidad no autorizada', function (TipoMensaje $tipo) {
    $accion = accion([], $canal, $respondedor, $logger);

    $accion(mensaje($tipo, nombre: 'a.pdf'));

    expect($respondedor->recibidos)->toBe([])
        ->and($canal->enviados())->toBe([]);
})->with(fn () => [
    'texto' => TipoMensaje::Texto,
    'no soportado (la lista blanca va antes que RF-11.9)' => TipoMensaje::NoSoportado,
    'documento' => TipoMensaje::Documento,
]);

it('RF-17.5 autoriza por el par canal e identidad', function () {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);

    $accion(mensaje(canal: Canal::Whatsapp, identidad: '900001'));
    expect($respondedor->recibidos)->toBe([]);

    $accion(mensaje(canal: Canal::Telegram, identidad: '900001'));
    expect($respondedor->recibidos)->toHaveCount(1);
});

it('RF-11.9 responde los tipos aceptados sin descargar', function (TipoMensaje $tipo, ?string $nombre) {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);

    $accion(mensaje($tipo, nombre: $nombre));

    expect($canal->enviados())->toHaveCount(1)
        ->and($canal->enviados()[0]['identidad'])->toBe('900001')
        ->and(strtolower($canal->enviados()[0]['texto']))->toContain('pdf')->toContain('xlsx')->toContain('csv')
        ->and($canal->descargas())->toBe([])
        ->and($respondedor->recibidos)->toBe([]);
})->with(fn () => [
    'sticker/video/audio/ubicación (NoSoportado)' => [TipoMensaje::NoSoportado, null],
    '.xls' => [TipoMensaje::Documento, 'a.xls'],
    '.xlsm' => [TipoMensaje::Documento, 'a.xlsm'],
    '.docx' => [TipoMensaje::Documento, 'a.docx'],
    'sin nombre' => [TipoMensaje::Documento, null],
    'doble extensión' => [TipoMensaje::Documento, 'factura.pdf.exe'],
]);

it('RF-11.9 entrega al respondedor los tipos aceptados', function (TipoMensaje $tipo, ?string $nombre) {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);

    $accion(mensaje($tipo, nombre: $nombre));

    expect($respondedor->recibidos)->toHaveCount(1)
        ->and($canal->descargas())->toBe([])
        ->and($canal->enviados())->toHaveCount(1)
        ->and($canal->enviados()[0]['texto'])->toBe('respuesta fija');
})->with(fn () => [
    'texto' => [TipoMensaje::Texto, null],
    'voz' => [TipoMensaje::Voz, null],
    'foto' => [TipoMensaje::Foto, null],
    'a.pdf' => [TipoMensaje::Documento, 'a.pdf'],
    'A.PDF' => [TipoMensaje::Documento, 'A.PDF'],
    'b.xlsx' => [TipoMensaje::Documento, 'b.xlsx'],
    'c.csv' => [TipoMensaje::Documento, 'c.csv'],
]);
