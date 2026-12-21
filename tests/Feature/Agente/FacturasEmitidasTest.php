<?php

use App\Application\Agente\Agente;
use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Herramientas\ValidacionRechazada;
use App\Application\Canal\Respondedor;
use App\Domain\Compartido\Dinero;
use App\Domain\Facturacion\EstadoCuv;
use App\Models\TurnoConversacion;
use Illuminate\Support\Facades\Log;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Tests\Support\EscenarioAgente;
use Tests\Support\Sintetico;

const HERRAMIENTAS_RF02 = ['facturas_emitidas_por_eps'];

function emitidasCargar(EscenarioAgente $e): void
{
    $a = Sintetico::eps('EPS-A', 'Entidad A');
    $b = Sintetico::eps('EPS-B', 'Entidad B');
    $e->fake->conFacturas(
        Sintetico::factura('FAC-001', $a, Dinero::pesos(100_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-01 08:00:00')),
        Sintetico::factura('FAC-002', $a, Dinero::pesos(200_000), EstadoCuv::Enviado, Sintetico::bogota('2026-12-10 08:00:00')),
        Sintetico::factura('FAC-003', $b, Dinero::centavos(50_000_50), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-15 08:00:00')),
        Sintetico::factura('FAC-004', $b, Dinero::pesos(1_000), EstadoCuv::SinEnviar, Sintetico::bogota('2026-12-16 08:00:00')),
        Sintetico::factura('FAC-NOV', $b, Dinero::pesos(7), EstadoCuv::SinEnviar, Sintetico::bogota('2026-11-30 23:30:00')),
    );
}

/** Reconstruye el agente tras cambiar la config (el catálogo se arma al resolver). */
function emitidasReconstruirAgente(): void
{
    app()->forgetInstance(Agente::class);
    app()->instance(Respondedor::class, app(Agente::class));
}

function emitidasClaves(mixed $valor): array
{
    $claves = [];
    if (is_array($valor)) {
        foreach ($valor as $k => $v) {
            if (is_string($k)) {
                $claves[] = $k;
            }
            array_push($claves, ...emitidasClaves($v));
        }
    }

    return $claves;
}

const RANGO_DICIEMBRE = ['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31'];

it('RF-02.1 la herramienta de facturas emitidas agrupa por EPS con cantidad y total', function () {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', RANGO_DICIEMBRE)->responderTexto('ok');

    $e->enviar('facturas de diciembre');

    $json = $e->resultadoJson(2);
    $a = collect($json['grupos'])->firstWhere('eps_codigo', 'EPS-A');
    $b = collect($json['grupos'])->firstWhere('eps_codigo', 'EPS-B');
    expect($json['rango'])->toBe(['desde' => '2026-12-01', 'hasta' => '2026-12-31', 'dias' => 31])
        ->and($json['cantidad_total'])->toBe(4) // FAC-NOV queda fuera
        ->and($json['total_centavos'])->toBe(30_000_000 + 5_000_050 + 100_000)
        ->and($json)->toHaveKey('total_texto')->toHaveKey('consultado_en')
        ->and($a['cantidad'])->toBe(2)
        ->and($a['total_centavos'])->toBe(30_000_000)
        ->and($b['cantidad'])->toBe(2)
        ->and($b['total_centavos'])->toBe(5_100_050)
        ->and(collect($a['detalle'])->pluck('numero')->all())->toEqualCanonicalizing(['FAC-001', 'FAC-002'])
        ->and(json_encode($json))->not->toContain('FAC-NOV')
        ->and($e->fuente->lecturas)->toBe(1)
        ->and($e->ultimoEnviado())->toContain('10:30'); // RF-00.4
});

it('RF-02.1 el total global de la herramienta no se afecta al truncar grupos', function () {
    $e = EscenarioAgente::crear();
    config(['agente.herramientas.max_grupos' => 1]);
    emitidasReconstruirAgente();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', RANGO_DICIEMBRE)->responderTexto('ok');

    $e->enviar('facturas de diciembre');

    $json = $e->resultadoJson(2);
    expect($json['grupos'])->toHaveCount(1)
        ->and($json['grupos_truncados'])->toBeTrue()
        ->and($json['cantidad_total'])->toBe(4)
        ->and($json['total_centavos'])->toBe(35_100_050);
});

it('RF-02.1 ningún resultado ni texto al LLM incluye datos de facturador', function () {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta('facturas_emitidas_por_eps', RANGO_DICIEMBRE)->responderTexto('ok');

    $e->enviar('facturas de diciembre y quién las hizo');

    // RF-02.2 retirado: Radi no habla de facturadores (ni nombre, ni código, ni alias).
    $claves = array_map('strtolower', emitidasClaves($e->resultadoJson(2)));
    expect(array_intersect($claves, ['facturador', 'facturadores', 'usuario', 'codigo_facturador', 'codigo_oculto']))->toBe([])
        ->and(strtolower($e->todoLoEnviadoAlModelo()))->not->toContain('codigo_facturador')->not->toContain('facturador_')
        ->and(class_exists('App\\Domain\\Facturacion\\Facturador'))->toBeFalse()
        ->and(class_exists('App\\Application\\Actions\\ResumirProductividadFacturadores'))->toBeFalse();
});

it('RF-06.6 el prompt v2 indica no hablar de facturadores', function () {
    $prompt = mb_strtolower(file_get_contents(resource_path('prompts/radi/sistema-v2.md')));

    expect($prompt)->toMatch('/\\bno\\b[^.]{0,120}facturador/su');
});

it('RF-02.3 informa al LLM que la fecha inicial es posterior a la final sin consultar la fuente', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta($herramienta, ['fecha_inicio' => '2026-12-20', 'fecha_fin' => '2026-12-19'])->responderTexto('no pude');

    $e->enviar('rango al revés');

    $r = EscenarioAgente::resultadosDe($e->modelo->solicitudes()[1]);
    expect($r)->toHaveCount(1)
        ->and($r[0]->esError)->toBeTrue()
        ->and($r[0]->contenido)->toBe(ValidacionRechazada::inicioPosteriorAFin()->getMessage())
        ->and($r[0]->contenido)->not->toContain('2026-12-20')->not->toContain('2026-12-19')
        ->and($e->fuente->lecturas)->toBe(0);
})->with(HERRAMIENTAS_RF02);

it('RF-02.5 informa al LLM el formato de fecha inválido sin consultar la fuente', function (string $herramienta, array $argumentos, ?string $eco) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta($herramienta, $argumentos)->responderTexto('no pude');

    $e->enviar('fechas raras');

    $r = EscenarioAgente::resultadosDe($e->modelo->solicitudes()[1]);
    expect($r)->toHaveCount(1)
        ->and($r[0]->esError)->toBeTrue()
        ->and($r[0]->contenido)->toBe(ValidacionRechazada::formatoFecha()->getMessage())
        ->and($e->fuente->lecturas)->toBe(0);
    if ($eco !== null) {
        expect($r[0]->contenido)->not->toContain($eco);
    }
})->with(HERRAMIENTAS_RF02)->with([
    'fecha inexistente' => [['fecha_inicio' => '2026-02-30', 'fecha_fin' => '2026-03-01'], '2026-02-30'],
    'dd/mm/aaaa' => [['fecha_inicio' => '20/12/2026', 'fecha_fin' => '2026-12-31'], '20/12/2026'],
    'clave ausente' => [['fecha_inicio' => '2026-12-01'], null],
    'entero' => [['fecha_inicio' => 20261201, 'fecha_fin' => '2026-12-31'], '20261201'],
    'cadena de 5000 caracteres' => [['fecha_inicio' => str_repeat('9', 5000), 'fecha_fin' => '2026-12-31'], str_repeat('9', 50)],
]);

it('RF-02.5 una clave extra en los argumentos da el error genérico de argumentos sin consultar la fuente', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta($herramienta, [...RANGO_DICIEMBRE, 'facturador' => 'fact-ana'])->responderTexto('no pude');

    $e->enviar('con filtro extra');

    $r = EscenarioAgente::resultadosDe($e->modelo->solicitudes()[1]);
    expect($r[0]->esError)->toBeTrue()
        ->and($r[0]->contenido)->toBe(CatalogoHerramientas::ERROR_ARGUMENTOS)
        ->and($e->fuente->lecturas)->toBe(0);
})->with(HERRAMIENTAS_RF02);

it('RF-02.6 informa al LLM el tope de días sin consultar la fuente', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    expect(config('sistema_fuente.rango_max_dias'))->toBe(31);
    $e->modelo->llamarHerramienta($herramienta, ['fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-02-01'])->responderTexto('no pude');

    $e->enviar('rango largo');

    $r = EscenarioAgente::resultadosDe($e->modelo->solicitudes()[1]);
    expect($r[0]->esError)->toBeTrue()
        ->and($r[0]->contenido)->toBe(ValidacionRechazada::excedeMaximo(31)->getMessage())
        ->and($r[0]->contenido)->toContain('31')
        ->and($r[0]->contenido)->not->toContain('2026-02-01')
        ->and($e->fuente->lecturas)->toBe(0);
})->with(HERRAMIENTAS_RF02);

it('RF-02.6 un rango de exactamente 31 días sí se consulta', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta($herramienta, ['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31'])->responderTexto('ok');

    $e->enviar('diciembre completo');

    expect(EscenarioAgente::resultadosDe($e->modelo->solicitudes()[1])[0]->esError)->toBeFalse()
        ->and($e->fuente->lecturas)->toBe(1);
})->with(HERRAMIENTAS_RF02);

it('RF-00.2 corta el turno si la fuente cae en las herramientas de RF-02', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->fake->fallarConFuenteNoDisponible();
    $e->modelo->llamarHerramienta($herramienta, RANGO_DICIEMBRE)->responderTexto('no debería llegar');

    $e->enviar('diciembre');

    expect($e->textosEnviados())->toBe([config('agente.mensajes.fuente_no_disponible')])
        ->and($e->modelo->solicitudes())->toHaveCount(1)
        ->and(TurnoConversacion::count())->toBe(0);
})->with(HERRAMIENTAS_RF02);

it('RF-06.7 los resultados de RF-02 solo llevan claves de la lista blanca', function (string $herramienta) {
    $e = EscenarioAgente::crear();
    emitidasCargar($e);
    $e->modelo->llamarHerramienta($herramienta, RANGO_DICIEMBRE)->responderTexto('ok');

    $e->enviar('diciembre');

    $permitidas = [
        'consultado_en', 'rango', 'desde', 'hasta', 'dias', 'cantidad_total', 'total_centavos', 'total_texto',
        'grupos', 'eps_codigo', 'eps_nombre', 'cantidad', 'detalle', 'detalle_truncado', 'numero', 'fecha',
        'valor_centavos', 'valor_texto', 'grupos_truncados',
    ];
    expect(array_diff(emitidasClaves($e->resultadoJson(2)), $permitidas))->toBe([]);
})->with(HERRAMIENTAS_RF02);

it('soporte T4a: los logs del agente no llevan fechas de los argumentos', function () {
    $e = EscenarioAgente::crear();
    $espia = new class extends AbstractLogger
    {
        public array $registros = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->registros[] = $message.' '.json_encode($context, JSON_UNESCAPED_UNICODE);
        }

        public function channel(?string $nombre = null): static
        {
            return $this;
        }
    };
    Log::swap($espia);
    app()->instance(LoggerInterface::class, $espia);
    app()->instance('log', $espia);
    emitidasReconstruirAgente();
    emitidasCargar($e);
    $e->modelo
        ->llamarHerramienta('facturas_emitidas_por_eps', ['fecha_inicio' => '2026-12-03', 'fecha_fin' => '2026-12-28'])
        ->llamarHerramienta('facturas_emitidas_por_eps', ['fecha_inicio' => '2026-12-05', 'fecha_fin' => '2026-12-29'])
        ->llamarHerramienta('facturas_emitidas_por_eps', ['fecha_inicio' => '2026-13-45', 'fecha_fin' => '2026-12-31'])
        ->responderTexto('respuesta SI-DATO-PRIVADO');

    $e->enviar('productividad y facturas');

    $log = implode("\n", $espia->registros);
    expect($log)->not->toBe('')
        ->not->toContain('2026-12-03')->not->toContain('2026-12-28')->not->toContain('2026-12-05')
        ->not->toContain('2026-12-29')->not->toContain('2026-13-45')
        ->not->toContain('SI-DATO-PRIVADO');
});
