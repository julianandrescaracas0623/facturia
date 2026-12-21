<?php

declare(strict_types=1);

namespace App\Application\Agente;

/**
 * Prompt de sistema versionado (ADR 0010 punto 9). Debe fallar (excepción) si
 * la versión no existe o está vacía: nunca se llama al LLM sin instrucciones.
 */
interface PromptSistema
{
    public function contenido(): string;
}
