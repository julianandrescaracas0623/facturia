<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal;

use App\Application\Canal\Canal;
use App\Application\Canal\CanalMensajeria;
use App\Application\Canal\ReferenciaArchivo;

/**
 * Doble del canal para local/testing (RF-17.7): guarda lo enviado y las
 * descargas solicitadas, sin red.
 */
final class CanalEnMemoria implements CanalMensajeria
{
    /** @var list<array{identidad: string, texto: string}> */
    private array $enviados = [];

    /** @var list<array{referencia: string, rutaDestino: string}> */
    private array $descargas = [];

    public function __construct(private readonly Canal $canal = Canal::Telegram) {}

    public function canal(): Canal
    {
        return $this->canal;
    }

    public function enviarTexto(string $identidad, string $texto): void
    {
        $this->enviados[] = ['identidad' => $identidad, 'texto' => $texto];
    }

    public function descargar(ReferenciaArchivo $referencia, string $rutaDestino): void
    {
        $this->descargas[] = ['referencia' => $referencia->valor, 'rutaDestino' => $rutaDestino];
    }

    /** @return list<array{identidad: string, texto: string}> */
    public function enviados(): array
    {
        return $this->enviados;
    }

    /** @return list<array{referencia: string, rutaDestino: string}> */
    public function descargas(): array
    {
        return $this->descargas;
    }
}
