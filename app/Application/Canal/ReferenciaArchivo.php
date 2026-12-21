<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Identificador opaco de un archivo en el canal. Nunca es una URL: solo el
 * adaptador sabe convertirlo en una descarga (RF-11.10).
 */
final readonly class ReferenciaArchivo
{
    public function __construct(public string $valor) {}
}
