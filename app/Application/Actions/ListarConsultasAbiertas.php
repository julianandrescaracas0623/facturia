<?php

declare(strict_types=1);

namespace App\Application\Actions;

use App\Application\DTO\ReporteConsultasAbiertas;
use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Application\SistemaFuente\LeeConsultasAbiertas;
use Psr\Clock\ClockInterface;

/**
 * RF-03.1: consultas abiertas que entrega la fuente.
 */
final class ListarConsultasAbiertas
{
    public function __construct(
        private readonly LeeConsultasAbiertas $fuente,
        private readonly ClockInterface $reloj,
    ) {}

    /**
     * @throws FuenteNoDisponible
     */
    public function __invoke(): ReporteConsultasAbiertas
    {
        $consultadoEn = $this->reloj->now();

        return new ReporteConsultasAbiertas(
            array_values($this->fuente->consultasAbiertas()),
            $consultadoEn,
        );
    }
}
