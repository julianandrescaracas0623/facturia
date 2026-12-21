<?php

namespace Tests\Support;

use App\Application\SistemaFuente\SistemaFuente;
use App\Domain\Compartido\RangoFechas;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;
use Closure;

/**
 * Envuelve el FakeSistemaFuente y cuenta las lecturas, para probar que una
 * herramienta rechazada no consulta la fuente.
 */
final class FuenteEspia implements SistemaFuente
{
    public int $lecturas = 0;

    /** Se ejecuta en cada lectura (p. ej. para avanzar el reloj simulado). */
    public ?Closure $alLeer = null;

    public function __construct(public readonly FakeSistemaFuente $fake) {}

    public function pendientesPorFacturar(): array
    {
        $this->lecturas++;

        return $this->fake->pendientesPorFacturar();
    }

    public function consultasAbiertas(): array
    {
        $this->lecturas++;

        return $this->fake->consultasAbiertas();
    }

    public function facturasSinCuv(): array
    {
        $this->lecturas++;

        return $this->fake->facturasSinCuv();
    }

    public function facturasEmitidas(RangoFechas $rango): array
    {
        $this->lecturas++;
        if ($this->alLeer !== null) {
            ($this->alLeer)();
        }

        return $this->fake->facturasEmitidas($rango);
    }
}
