<?php

namespace Tests\Support;

use App\Application\SistemaFuente\SistemaFuente;
use App\Infrastructure\SistemaFuente\FakeSistemaFuente;

/**
 * Envuelve el FakeSistemaFuente y cuenta las lecturas, para probar que una
 * herramienta rechazada no consulta la fuente.
 */
final class FuenteEspia implements SistemaFuente
{
    public int $lecturas = 0;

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
}
