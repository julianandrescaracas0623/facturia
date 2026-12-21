<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Canal\Actions\ProcesarMensajeEntrante;
use App\Application\Canal\Actions\ProcesarPulsacionBoton;
use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ListaBlanca;
use App\Application\Canal\Reintentos;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Infrastructure\Canal\CanalEnMemoria;
use App\Infrastructure\Canal\EloquentListaBlanca;
use App\Infrastructure\Canal\EloquentReintentos;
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

        // ADR 0011: vigencia leída al resolver (config vigente).
        $this->app->bind(Reintentos::class, fn () => new EloquentReintentos(
            max(1, (int) config('canal.reintento.vigencia_min', 10)),
        ));

        $this->app->when([ProcesarMensajeEntrante::class, ProcesarPulsacionBoton::class, TelegramWebhookController::class])
            ->needs(LoggerInterface::class)
            ->give(fn () => Log::channel('seguridad'));

        $this->app->when(ProcesarPulsacionBoton::class)
            ->needs('$botonVencido')
            ->give(fn () => (string) config('canal.mensajes.boton_vencido'));
    }

    public function boot(): void
    {
        RateLimiter::for('webhook-telegram', function (Request $request) {
            $secreto = $request->header('X-Telegram-Bot-Api-Secret-Token');
            $valido = $this->app->make(VerificadorSecreto::class)
                ->esValido(is_string($secreto) ? $secreto : null);

            // Sin secreto válido: por IP (no comparte cupo con Telegram legítimo).
            if (! $valido) {
                return Limit::perMinute((int) config('canal.webhook_por_minuto', 120))
                    ->by('ip:'.$request->ip());
            }

            // Con secreto válido: por identidad, para que un extraño no agote el
            // cupo de los autorizados (todos llegan desde las IP de Telegram).
            $identidad = data_get($request->json()->all(), 'message.chat.id')
                ?? data_get($request->json()->all(), 'callback_query.message.chat.id');

            return Limit::perMinute((int) config('canal.webhook_por_identidad_por_minuto', 30))
                ->by('identidad:'.(is_scalar($identidad) ? (string) $identidad : 'desconocida'));
        });
    }
}
