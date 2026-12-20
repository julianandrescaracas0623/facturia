<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

use App\Domain\Consultas\Consulta;

interface LeeConsultasAbiertas
{
    /**
     * @return list<Consulta>
     *
     * @throws FuenteNoDisponible
     */
    public function consultasAbiertas(): array;
}
