<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\Respondedor;
use App\Application\Canal\RespuestaNoDisponible;
use App\Infrastructure\Canal\CanalEnMemoria;
use App\Infrastructure\Canal\EloquentListaBlanca;
use App\Infrastructure\Canal\Telegram\CanalTelegram;
use App\Infrastructure\Canal\Telegram\VerificadorSecreto;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Liga el canal de mensajería según `canal.mensajeria` (RF-17.2).
 *
 * Falla cerrado: un valor ausente o desconocido no liga nada útil y resolver
 * CanalMensajeria lanza (RF-17.3); CanalEnMemoria solo en local/testing (RF-17.7).
 * La decisión se toma al resolver, no al registrar, para leer la config vigente.
 */
final class CanalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CanalTelegram::class, function (Application $app) {
            $token = config('canal.telegram.token');
            if (! is_string($token) || $token === '') {
                throw new BindingResolutionException('El canal Telegram no tiene token configurado.');
            }

            return new CanalTelegram($token, $app->make(HttpFactory::class));
        });

        // Closure, no alias: los alias sobreviven a unset() (ver BindingTest).
        $this->app->bind(CanalMensajeria::class, function (Application $app) {
            $mensajeria = config('canal.mensajeria');

            if ($mensajeria === Canal::Telegram->value) {
                return $app->make(CanalTelegram::class);
            }

            if ($mensajeria === 'memoria' && $app->environment(['local', 'testing'])) {
                return new CanalEnMemoria(Canal::Telegram);
            }

            throw new BindingResolutionException('No hay canal de mensajería configurado.');
        });

        $this->app->bind(
            VerificadorSecreto::class,
            fn () => new VerificadorSecreto(config('canal.telegram.webhook_secret')),
        );

        $this->app->bind(ListaBlanca::class, EloquentListaBlanca::class);
        $this->app->bind(Respondedor::class, RespuestaNoDisponible::class);

        $this->app->when(ProcesarMensajeEntrante::class)
            ->needs(LoggerInterface::class)
            ->give(fn () => Log::channel('seguridad'));
    }

    public function boot(): void
    {
        RateLimiter::for(
            'webhook-telegram',
            fn (Request $request) => Limit::perMinute((int) config('canal.webhook_por_minuto', 120))->by($request->ip()),
        );
    }
}
