<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Metadatos del archivo tal como los declara el canal (no verificados).
 */
final readonly class ArchivoDeclarado
{
    public function __construct(
        public ?string $nombre = null,
        public ?string $tipoMime = null,
        public ?int $tamanoBytes = null,
        public ?int $duracionSegundos = null,
        public ?int $ancho = null,
        public ?int $alto = null,
    ) {}
}
