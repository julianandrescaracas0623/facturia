<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Mensaje normalizado e independiente del canal (RF-17.4). Serializable para
 * la cola (que lo guarda cifrado).
 */
final readonly class MensajeEntrante
{
    public function __construct(
        public Canal $canal,
        public string $identidad,
        public TipoMensaje $tipo,
        public ?string $texto,
        public ?ArchivoDeclarado $archivo,
        public ?ReferenciaArchivo $referencia,
        public string $idMensaje,
    ) {}
}
