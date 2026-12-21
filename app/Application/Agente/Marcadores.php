<?php

declare(strict_types=1);

namespace App\Application\Agente;

/**
 * Marcadores que el prompt ordena al LLM responder tal cual (ADR 0010 punto 5).
 * Si aparecen, el motor descarta texto y llamadas y envía el texto fijo de
 * configuración: el juicio lo hace el LLM, el texto lo pone el motor.
 */
final class Marcadores
{
    public const FUERA_DE_ALCANCE = '[[RADI_FUERA_DE_ALCANCE]]';

    public const CIERRE_CLINICO = '[[RADI_CIERRE_CLINICO]]';
}
