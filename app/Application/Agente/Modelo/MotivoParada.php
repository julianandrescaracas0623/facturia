<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

enum MotivoParada: string
{
    case FinTurno = 'fin_turno';
    case UsoHerramienta = 'uso_herramienta';
    case LimiteTokens = 'limite_tokens';
    case Otro = 'otro';
}
