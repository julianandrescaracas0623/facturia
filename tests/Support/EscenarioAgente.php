<?php

namespace Tests\Support;

use App\Application\Agente\Agente;
use App\Application\Agente\Modelo\Bloque;
use App\Application\Agente\Modelo\BloqueTexto;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\Modelo\ResultadoHerramienta;
use App\Application\Agente\Modelo\Rol;
use App\Application\Agente\Modelo\SolicitudModelo;
use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\Actions\ProcesarPulsacionBoton;
use App\Application\Canal\ArchivoDeclarado;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\MensajeEntrante;
use App\Application\Canal\PulsacionBoton;
use App\Application\Canal\ReferenciaArchivo;
use App\Application\Canal\Respondedor;
use App\Application\Canal\TipoMensaje;
use App\Application\SistemaFuente\SistemaFuente;
use App\Infrastructure\Canal\CanalEnMemoria;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Illuminate\Support\Carbon;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Arma el agente real con dobles: FakeModeloLenguaje, FakeSistemaFuente (con
 * espía), CanalEnMemoria y MockClock. Todo dentro del contenedor, para que el
 * resto (prompt, historial, catálogo, mensajes y límites) lo resuelva el
 * provider real. Reloj fijo: 2026-12-20 15:30 UTC = 10:30 en America/Bogota.
 */
final class EscenarioAgente
{
    public const AHORA = '2026-12-20 15:30:00';

    public const IDENTIDAD = '900001';

    public FakeModeloLenguaje $modelo;

    public FakeSistemaFuente $fake;

    public FuenteEspia $fuente;

    public CanalEnMemoria $canal;

    public MockClock $reloj;

    private int $secuencia = 0;

    public static function crear(): self
    {
        $e = new self;
        $e->modelo = new FakeModeloLenguaje;
        $e->fake = new FakeSistemaFuente;
        $e->fuente = new FuenteEspia($e->fake);
        $e->canal = new CanalEnMemoria(Canal::Telegram);
        $e->reloj = new MockClock(self::AHORA, 'UTC');

        Carbon::setTestNow(Carbon::parse(self::AHORA, 'UTC'));

        app()->instance(ModeloLenguaje::class, $e->modelo);
        app()->instance(SistemaFuente::class, $e->fuente);
        app()->instance(ClockInterface::class, $e->reloj);
        app()->instance(CanalMensajeria::class, $e->canal);
        app()->instance(ListaBlanca::class, new class implements ListaBlanca
        {
            public function usuarioAutorizado(Canal $canal, string $identidad): ?int
            {
                return 1;
            }
        });
        app()->instance(Respondedor::class, app(Agente::class));

        return $e;
    }

    public function agente(): Agente
    {
        return app(Respondedor::class);
    }

    public static function mensaje(
        ?string $texto = 'hola',
        string $id = '1',
        TipoMensaje $tipo = TipoMensaje::Texto,
        Canal $canal = Canal::Telegram,
        string $identidad = self::IDENTIDAD,
    ): MensajeEntrante {
        $conArchivo = $tipo !== TipoMensaje::Texto;

        return new MensajeEntrante(
            canal: $canal,
            identidad: $identidad,
            tipo: $tipo,
            texto: $texto,
            archivo: $conArchivo ? new ArchivoDeclarado(nombre: 'a.pdf', tipoMime: null, tamanoBytes: 1000, duracionSegundos: null, ancho: null, alto: null) : null,
            referencia: $conArchivo ? new ReferenciaArchivo('REF-OPACA-1') : null,
            idMensaje: $id,
        );
    }

    /** Pasa un mensaje de texto por el flujo completo del canal (lista blanca, agente, envío). */
    public function enviar(string $texto, ?string $id = null): void
    {
        $this->procesar(self::mensaje($texto, $id ?? (string) ++$this->secuencia));
    }

    public function procesar(MensajeEntrante $mensaje): void
    {
        app(ProcesarMensajeEntrante::class)($mensaje);
    }

    /** Pasa una pulsación de botón por el flujo completo del canal (ProcesarPulsacionBoton). */
    public function pulsar(string $token, string $idPulsacion, string $identidad = self::IDENTIDAD, Canal $canal = Canal::Telegram): void
    {
        app(ProcesarPulsacionBoton::class)(new PulsacionBoton($canal, $identidad, $token, $idPulsacion));
    }

    /** Token del último botón de reintento enviado (null si no hubo). */
    public function ultimoToken(): ?string
    {
        $con = $this->canal->enviadosConBotones();

        return $con === [] ? null : $con[array_key_last($con)]['botones'][0]->token;
    }

    /** @return list<string> */
    public function textosEnviados(): array
    {
        return array_map(fn (array $e) => $e['texto'], $this->canal->enviados());
    }

    public function ultimoEnviado(): ?string
    {
        $t = $this->textosEnviados();

        return $t === [] ? null : $t[array_key_last($t)];
    }

    /**
     * Resultados de herramienta (esError, contenido) que llegaron al LLM en una solicitud.
     *
     * @return list<ResultadoHerramienta>
     */
    public static function resultadosDe(SolicitudModelo $solicitud): array
    {
        $out = [];
        foreach ($solicitud->mensajes as $m) {
            foreach ($m->bloques as $b) {
                if ($b instanceof ResultadoHerramienta) {
                    $out[] = $b;
                }
            }
        }

        return $out;
    }

    /** Resultado (JSON decodificado) de la única herramienta de la solicitud n (1 = primera). */
    public function resultadoJson(int $solicitud): array
    {
        $r = self::resultadosDe($this->modelo->solicitudes()[$solicitud - 1]);

        return json_decode($r[array_key_last($r)]->contenido, true, flags: JSON_THROW_ON_ERROR);
    }

    /** Todo lo que viaja al LLM, serializado, para buscar datos que no deben salir. */
    public function todoLoEnviadoAlModelo(): string
    {
        return json_encode(array_map(fn (SolicitudModelo $s) => $this->serializar($s), $this->modelo->solicitudes()), JSON_UNESCAPED_UNICODE);
    }

    public function serializar(SolicitudModelo $s): array
    {
        return [
            'sistema' => $s->sistema,
            'mensajes' => array_map(fn ($m) => [
                'rol' => $m->rol->name,
                'bloques' => array_map(fn (Bloque $b) => get_object_vars($b), $m->bloques),
            ], $s->mensajes),
            'herramientas' => array_map(fn ($h) => get_object_vars($h), $s->herramientas),
        ];
    }

    /** Textos de usuario/asistente (solo BloqueTexto) de una solicitud, con su rol. */
    public static function textosDe(SolicitudModelo $s): array
    {
        $out = [];
        foreach ($s->mensajes as $m) {
            foreach ($m->bloques as $b) {
                if ($b instanceof BloqueTexto) {
                    $out[] = [$m->rol, $b->texto];
                }
            }
        }

        return $out;
    }

    public static function rolUsuario(): Rol
    {
        return Rol::Usuario;
    }
}
