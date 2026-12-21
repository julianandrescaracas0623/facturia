<?php

declare(strict_types=1);

namespace App\Application\SistemaFuente;

/**
 * Puerto único de lectura del sistema fuente (RF-00.1, ADR 0004).
 * Compone los contratos chicos; los de escritura NO se extienden aquí.
 */
interface SistemaFuente extends LeeConsultasAbiertas, LeeFacturasEmitidas, LeeFacturasSinCuv, LeePendientesFacturar {}
