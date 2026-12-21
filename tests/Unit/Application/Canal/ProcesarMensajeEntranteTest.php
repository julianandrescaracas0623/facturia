<?php

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\ArchivoDeclarado;
use App\Application\Canal\Boton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respondedor;
use App\Application\Canal\Respuesta;
use App\Application\Canal\TipoMensaje;
use App\Infrastructure\Canal\CanalEnMemoria;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;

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

        /** @var list<array{mensaje: MensajeEntrante, enviadosAntes: int}> */
        public array $entregadas = [];

        public ?string $respuesta = 'respuesta fija';

        public ?CanalEnMemoria $canal = null;

        public function responder(MensajeEntrante $mensaje): ?Respuesta
        {
            $this->recibidos[] = $mensaje;

            return $this->respuesta === null ? null : new Respuesta($this->respuesta);
        }

        public function marcarEntregada(MensajeEntrante $mensaje): void
        {
            $this->entregadas[] = ['mensaje' => $mensaje, 'enviadosAntes' => count($this->canal?->enviados() ?? [])];
        }
    };
}

/** Reintentos doble: registra las anulaciones (T4b, ADR 0011). */
function reintentosEspia(): Reintentos
{
    return new class implements Reintentos
    {
        /** @var list<array{string, string}> */
        public array $anulados = [];

        public function ofrecer(Canal $canal, string $identidad, string $preguntaFiltrada, DateTimeImmutable $ahora): string
        {
            return str_repeat('A', 43);
        }

        public function anular(Canal $canal, string $identidad, DateTimeImmutable $ahora): void
        {
            $this->anulados[] = [$canal->value, $identidad];
        }

        public function consumir(PulsacionBoton $pulsacion, DateTimeImmutable $ahora): ?MensajeEntrante
        {
            return null;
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
    $respondedor->canal = $canal;

    return new ProcesarMensajeEntrante(
        listaBlanca: listaBlanca($autorizados),
        canal: $canal,
        respondedor: $respondedor,
        logger: $logger,
        reintentos: reintentosEspia(),
        reloj: new MockClock('2026-12-20 15:30:00', 'UTC'),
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

it('RF-06.11 no envía nada ni marca entrega cuando el respondedor devuelve null', function () {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);
    $respondedor->respuesta = null;

    $accion(mensaje());

    expect($respondedor->recibidos)->toHaveCount(1)
        ->and($canal->enviados())->toBe([])
        ->and($respondedor->entregadas)->toBe([]);
});

it('RF-06.11 marca la entrega solo después de enviar el texto', function () {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);

    $accion(mensaje());

    expect($canal->enviados())->toHaveCount(1)
        ->and($respondedor->entregadas)->toHaveCount(1)
        ->and($respondedor->entregadas[0]['enviadosAntes'])->toBe(1);
});

it('RF-06.11 no marca la entrega si el envío falla', function () {
    $accion = accion([['telegram', '900001']], $canal, $respondedor, $logger);
    // CanalEnMemoria es final: se usa un canal propio que lanza al enviar.
    $canalQueFalla = new class implements CanalMensajeria
    {
        public function canal(): Canal
        {
            return Canal::Telegram;
        }

        public function enviarTexto(string $identidad, string $texto): void
        {
            throw new RuntimeException('Telegram caído');
        }

        public function enviarTextoConBotones(string $identidad, string $texto, Boton ...$botones): void
        {
            throw new RuntimeException('Telegram caído');
        }

        public function acusarPulsacion(PulsacionBoton $pulsacion): void {}

        public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void {}
    };
    $accion = new ProcesarMensajeEntrante(listaBlanca([['telegram', '900001']]), $canalQueFalla, $respondedor, loggerEspia(), reintentosEspia(), new MockClock);

    expect(fn () => $accion(mensaje()))->toThrow(RuntimeException::class)
        ->and($respondedor->entregadas)->toBe([]);
});
