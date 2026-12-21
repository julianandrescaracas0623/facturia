<?php

use App\Application\Canal\Actions\ProcesarPulsacionBoton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\CanalNoDisponible;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\Reintentos;
use App\Application\Canal\Respondedor;
use App\Infrastructure\Canal\CanalEnMemoria;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;

const TOKEN_UNIT = 'Tk3-_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789ab';

afterEach(fn () => Mockery::close());

function pbLista(array $pares): ListaBlanca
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

function pbLogger(): object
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

function pbAccion(array $autorizados, CanalMensajeria $canal, Reintentos $reintentos, Respondedor $respondedor, object $logger): ProcesarPulsacionBoton
{
    return new ProcesarPulsacionBoton(
        listaBlanca: pbLista($autorizados),
        canal: $canal,
        respondedor: $respondedor,
        reintentos: $reintentos,
        reloj: new MockClock('2026-12-20 15:30:00', 'UTC'),
        logger: $logger,
        botonVencido: 'Ese botón ya no está vigente.',
    );
}

it('RF-11.2 descarta en silencio pulsaciones de identidades no autorizadas', function () {
    $canal = new CanalEnMemoria(Canal::Telegram);
    $reintentos = Mockery::mock(Reintentos::class);
    $reintentos->shouldNotReceive('consumir');
    $respondedor = Mockery::mock(Respondedor::class);
    $respondedor->shouldNotReceive('responder');
    $logger = pbLogger();

    pbAccion([['telegram', '111111']], $canal, $reintentos, $respondedor, $logger)(
        new PulsacionBoton(Canal::Telegram, '900001', TOKEN_UNIT, 'CBQ-0001'),
    );

    expect($canal->acuses())->toBe([])
        ->and($canal->enviados())->toBe([])
        ->and($logger->registros)->not->toBeEmpty()
        ->and(implode("\n", $logger->registros))->toContain('900001')->not->toContain(TOKEN_UNIT)->not->toContain('CBQ-0001');
});

it('RF-11.2 la lista blanca se evalúa por el par (canal, identidad)', function () {
    $canal = new CanalEnMemoria(Canal::Telegram);
    $reintentos = Mockery::mock(Reintentos::class);
    $reintentos->shouldNotReceive('consumir');
    $respondedor = Mockery::mock(Respondedor::class);

    pbAccion([['telegram', '900001']], $canal, $reintentos, $respondedor, pbLogger())(
        new PulsacionBoton(Canal::Whatsapp, '900001', TOKEN_UNIT, 'CBQ-0001'),
    );

    expect($canal->acuses())->toBe([])->and($canal->enviados())->toBe([]);
});

it('RF-11.14 acusa la pulsación y responde el texto fijo sin consultar al respondedor si el token no se consume', function () {
    $canal = new CanalEnMemoria(Canal::Telegram);
    $reintentos = Mockery::mock(Reintentos::class);
    $reintentos->shouldReceive('consumir')->once()->andReturn(null);
    $respondedor = Mockery::mock(Respondedor::class);
    $respondedor->shouldNotReceive('responder');

    pbAccion([['telegram', '900001']], $canal, $reintentos, $respondedor, pbLogger())(
        new PulsacionBoton(Canal::Telegram, '900001', TOKEN_UNIT, 'CBQ-0001'),
    );

    expect($canal->acuses())->toHaveCount(1)
        ->and($canal->enviados())->toBe([['identidad' => '900001', 'texto' => 'Ese botón ya no está vigente.']]);
});

it('RF-11.14 si el acuse falla, se registra sin el token y se sigue procesando', function () {
    $canal = Mockery::mock(CanalMensajeria::class);
    $canal->shouldReceive('acusarPulsacion')->once()->andThrow(CanalNoDisponible::alEnviar());
    $canal->shouldReceive('enviarTexto')->once()->with('900001', 'Ese botón ya no está vigente.');
    $reintentos = Mockery::mock(Reintentos::class);
    $reintentos->shouldReceive('consumir')->once()->andReturn(null);
    $respondedor = Mockery::mock(Respondedor::class);
    $logger = pbLogger();

    pbAccion([['telegram', '900001']], $canal, $reintentos, $respondedor, $logger)(
        new PulsacionBoton(Canal::Telegram, '900001', TOKEN_UNIT, 'CBQ-0001'),
    );

    expect(implode("\n", $logger->registros))->not->toContain(TOKEN_UNIT);
});
