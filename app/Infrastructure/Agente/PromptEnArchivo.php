<?php

declare(strict_types=1);

namespace App\Infrastructure\Agente;

use App\Application\Agente\PromptSistema;
use RuntimeException;

/**
 * Lee `sistema-{version}.md` del directorio de prompts (ADR 0010 punto 9).
 * La versión debe tener formato `v<n>` (evita recorrer rutas); archivo
 * inexistente o vacío → excepción (falla cerrado, RF-06.6).
 */
final readonly class PromptEnArchivo implements PromptSistema
{
    public function __construct(
        private string $directorio,
        private mixed $version,
    ) {}

    public function contenido(): string
    {
        if (! is_string($this->version) || preg_match('/^v[0-9]+$/D', $this->version) !== 1) {
            throw new RuntimeException('Versión del prompt de sistema inválida.');
        }

        $ruta = rtrim($this->directorio, '/').'/sistema-'.$this->version.'.md';
        $contenido = is_file($ruta) ? file_get_contents($ruta) : false;

        if ($contenido === false || trim($contenido) === '') {
            throw new RuntimeException('El prompt de sistema no existe o está vacío.');
        }

        return trim($contenido);
    }
}
