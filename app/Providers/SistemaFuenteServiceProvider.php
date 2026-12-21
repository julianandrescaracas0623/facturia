<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\SistemaFuente\LeeConsultasAbiertas;
use App\Application\SistemaFuente\LeeFacturasEmitidas;
use App\Application\SistemaFuente\LeeFacturasSinCuv;
use App\Application\SistemaFuente\LeePendientesFacturar;
use App\Application\SistemaFuente\LimitesConsultaFuente;
use App\Application\SistemaFuente\SistemaFuente;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * Liga los puertos del sistema fuente (ADR 0004).
 *
 * El Fake solo se liga en local/testing. En cualquier otro entorno
 * SistemaFuente queda sin implementación y resolverlo falla (fallar cerrado).
 */
final class SistemaFuenteServiceProvider extends ServiceProvider
{
    /** @var list<class-string> */
    private const CONTRATOS_DE_LECTURA = [
        LeePendientesFacturar::class,
        LeeConsultasAbiertas::class,
        LeeFacturasSinCuv::class,
        LeeFacturasEmitidas::class,
    ];

    public function register(): void
    {
        $this->app->singleton(ClockInterface::class, fn () => new NativeClock);

        // Tope de días del rango (RF-02.6): config por PR, sin `.env`.
        $this->app->bind(LimitesConsultaFuente::class, fn () => new LimitesConsultaFuente(
            (int) config('sistema_fuente.rango_max_dias', 31),
        ));

        if ($this->app->environment(['local', 'testing'])) {
            $this->app->singleton(FakeSistemaFuente::class);
            // Closure, no alias: los alias sobreviven a unset() y harían que el
            // Fake se resolviera aunque se retire el binding de SistemaFuente.
            $this->app->singleton(
                SistemaFuente::class,
                fn (Application $app) => $app->make(FakeSistemaFuente::class),
            );
        }

        // Un único punto de cambio: cada contrato chico delega en SistemaFuente.
        foreach (self::CONTRATOS_DE_LECTURA as $contrato) {
            $this->app->bind(
                $contrato,
                fn (Application $app) => $app->make(SistemaFuente::class),
            );
        }
    }
}
