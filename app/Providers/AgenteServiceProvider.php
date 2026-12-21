<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Agente\Agente;
use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Herramientas\ConsultasAbiertas;
use App\Application\Agente\Herramientas\FacturasSinCuv;
use App\Application\Agente\Herramientas\PendientesPorFacturar;
use App\Application\Agente\HistorialConversacion;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\MensajesAgente;
use App\Application\Agente\Modelo\ModeloLenguaje;
use App\Application\Agente\PromptSistema;
use App\Application\Canal\Respondedor;
use App\Application\Canal\RespuestaNoDisponible;
use App\Infrastructure\Agente\EloquentHistorialConversacion;
use App\Infrastructure\Agente\PromptEnArchivo;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Liga el motor del agente (ADR 0010).
 *
 * Falla cerrado (punto 2): `agente.modelo = fake` solo en local/testing;
 * vacío, desconocido o `fake` en otro entorno → ModeloLenguaje no resuelve y
 * Respondedor es RespuestaNoDisponible. `anthropic` llega en T3. Las decisiones
 * se toman al resolver (closures), no al registrar, para leer la config vigente.
 */
final class AgenteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ModeloLenguaje::class, function (Application $app) {
            if ($this->modeloFalsoPermitido($app)) {
                return new FakeModeloLenguaje(respuestaPorDefecto: $app->environment('local'));
            }

            throw new BindingResolutionException('No hay modelo de lenguaje configurado.');
        });

        $this->app->bind(Respondedor::class, function (Application $app) {
            return $this->modeloFalsoPermitido($app)
                ? $app->make(Agente::class)
                : new RespuestaNoDisponible;
        });

        // Lista cerrada, enumerada en código (RF-06.5): agregar una herramienta exige un PR.
        $this->app->bind(CatalogoHerramientas::class, fn (Application $app) => new CatalogoHerramientas(
            $app->make(PendientesPorFacturar::class),
            $app->make(ConsultasAbiertas::class),
            $app->make(FacturasSinCuv::class),
        ));

        // Alias (sobrevive a unset del contrato): siempre se resuelve contra la
        // versión configurada vigente y falla cerrado si no es válida.
        $this->app->bind(PromptEnArchivo::class, fn () => new PromptEnArchivo(
            resource_path('prompts/radi'),
            config('agente.prompt_version'),
        ));
        $this->app->alias(PromptEnArchivo::class, PromptSistema::class);

        $this->app->bind(HistorialConversacion::class, EloquentHistorialConversacion::class);

        $this->app->bind(MensajesAgente::class, fn () => new MensajesAgente(
            fueraDeAlcance: (string) config('agente.mensajes.fuera_de_alcance'),
            cierreClinico: (string) config('agente.mensajes.cierre_clinico'),
            llmNoDisponible: (string) config('agente.mensajes.llm_no_disponible'),
            fuenteNoDisponible: (string) config('agente.mensajes.fuente_no_disponible'),
            sinRespuesta: (string) config('agente.mensajes.sin_respuesta'),
            medioNoDisponible: (string) config('agente.mensajes.medio_no_disponible'),
        ));

        $this->app->bind(LimitesAgente::class, fn () => new LimitesAgente(
            maxIteraciones: (int) config('agente.max_iteraciones', 5),
            intercambiosMax: (int) config('agente.historial.intercambios_max', 5),
            vigenciaMin: (int) config('agente.historial.vigencia_min', 60),
            maxDetalle: (int) config('agente.herramientas.max_detalle', 50),
            zonaHoraria: (string) config('agente.zona_horaria', 'America/Bogota'),
            maxLlamadasHerramienta: (int) config('agente.max_llamadas_herramienta', 8),
            maxGrupos: (int) config('agente.herramientas.max_grupos', 30),
        ));
    }

    private function modeloFalsoPermitido(Application $app): bool
    {
        return config('agente.modelo') === 'fake' && $app->environment(['local', 'testing']);
    }
}
