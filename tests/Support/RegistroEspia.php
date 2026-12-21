<?php

namespace Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** Logger PSR-3 que acumula cada línea (mensaje + contexto) para inspeccionarla. */
final class RegistroEspia extends AbstractLogger
{
    /** @var list<string> */
    public array $registros = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->registros[] = $message.' '.json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    public function channel(?string $nombre = null): static
    {
        return $this;
    }

    public function todo(): string
    {
        return implode("\n", $this->registros);
    }
}
