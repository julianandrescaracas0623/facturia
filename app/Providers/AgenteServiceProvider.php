<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Agente\Agente;
use App\Application\Agente\Herramientas\CatalogoHerramientas;
use App\Application\Agente\Herramientas\ConsultasAbiertas;
use App\Application\Agente\Herramientas\FacturasEmitidasPorEps;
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
use App\Infrastructure\Llm\ClienteAnthropicFactory;
use App\Infrastructure\Llm\FakeModeloLenguaje;
use App\Infrastructure\Llm\ModeloLenguajeAnthropic;
use App\Infrastructure\Llm\ParametrosAnthropic;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Liga el motor del agente (ADR 0010).
 *
 * Falla cerrado (punto 2 y 11.2): `agente.modelo = fake` solo en
 * local/testing; `anthropic` en cualquier entorno, solo con API key no vacía;
 * vacío, desconocido, `fake` en otro entorno o `anthropic` sin key →
 * ModeloLenguaje no resuelve y Respondedor es RespuestaNoDisponible. Una
 * configuración de Anthropic inválida lanza al resolver. Las decisiones se
 * toman al resolver (closures), no al registrar, para leer la config vigente.
 */
final class AgenteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ModeloLenguaje::class, function (Application $app) {
            if ($this->modeloFalsoPermitido($app)) {
                return new FakeModeloLenguaje(respuestaPorDefecto: $app->environment('local'));
            }

            if ($this->anthropicConfigurado()) {
                $parametros = $app->make(ParametrosAnthropic::class);

                return new ModeloLenguajeAnthropic(
                    $app->make(ClienteAnthropicFactory::class)->crear($this->apiKeyAnthropic(), $parametros),
                    $parametros,
                    $app->make(LoggerInterface::class),
                );
            }

            throw new BindingResolutionException('No hay modelo de lenguaje configurado.');
        });

        $this->app->bind(Respondedor::class, function (Application $app) {
            return $this->modeloFalsoPermitido($app) || $this->anthropicConfigurado()
                ? $app->make(Agente::class)
                : new RespuestaNoDisponible;
        });

        $this->app->bind(ParametrosAnthropic::class, fn () => ParametrosAnthropic::desdeConfig(
            (array) config('agente.anthropic', []),
        ));

        // Explícito (sin esto el contenedor inyectaría un HandlerStack vacío) y
        // `bindIf`: no pisa una fábrica ya ligada (las pruebas ligan una sin red).
        $this->app->bindIf(ClienteAnthropicFactory::class, fn () => new ClienteAnthropicFactory);

        // Lista cerrada, enumerada en código (RF-06.5): agregar una herramienta exige un PR.
        // El orden es fijo: forma parte del prefijo cacheable (ADR 0010 11.5).
        $this->app->bind(CatalogoHerramientas::class, fn (Application $app) => new CatalogoHerramientas(
            $app->make(PendientesPorFacturar::class),
            $app->make(ConsultasAbiertas::class),
            $app->make(FacturasSinCuv::class),
            $app->make(FacturasEmitidasPorEps::class),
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
            plazoAgotado: (string) config('agente.mensajes.plazo_agotado'),
        ));

        $this->app->bind(LimitesAgente::class, fn () => new LimitesAgente(
            maxIteraciones: (int) config('agente.max_iteraciones', 5),
            intercambiosMax: (int) config('agente.historial.intercambios_max', 5),
            vigenciaMin: (int) config('agente.historial.vigencia_min', 60),
            maxDetalle: (int) config('agente.herramientas.max_detalle', 50),
            zonaHoraria: (string) config('agente.zona_horaria', 'America/Bogota'),
            maxLlamadasHerramienta: (int) config('agente.max_llamadas_herramienta', 8),
            maxGrupos: (int) config('agente.herramientas.max_grupos', 30),
            plazoTurnoS: (int) config('agente.plazo_turno_s', 210),
        ));
    }

    private function modeloFalsoPermitido(Application $app): bool
    {
        return config('agente.modelo') === 'fake' && $app->environment(['local', 'testing']);
    }

    private function anthropicConfigurado(): bool
    {
        return config('agente.modelo') === 'anthropic' && $this->apiKeyAnthropic() !== '';
    }

    private function apiKeyAnthropic(): string
    {
        $key = config('agente.anthropic.api_key');

        return is_string($key) ? trim($key) : '';
    }
}
