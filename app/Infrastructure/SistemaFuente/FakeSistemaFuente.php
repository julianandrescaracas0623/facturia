<?php

declare(strict_types=1);

namespace App\Infrastructure\SistemaFuente;

use App\Application\SistemaFuente\FuenteNoDisponible;
use App\Application\SistemaFuente\SistemaFuente;
use App\Domain\Compartido\RangoFechas;
use App\Domain\Consultas\Consulta;
use App\Domain\Facturacion\Factura;
use App\Domain\Facturacion\PendienteFacturar;

/**
 * Doble en memoria del sistema fuente, solo para local/testing.
 * Empieza vacío; se carga con datos sintéticos de forma fluida.
 */
final class FakeSistemaFuente implements SistemaFuente
{
    /** @var list<PendienteFacturar> */
    private array $pendientes = [];

    /** @var list<Consulta> */
    private array $consultas = [];

    /** @var list<Factura> */
    private array $facturas = [];

    private bool $caida = false;

    public function conPendientes(PendienteFacturar ...$pendientes): self
    {
        array_push($this->pendientes, ...$pendientes);

        return $this;
    }

    public function conConsultasAbiertas(Consulta ...$consultas): self
    {
        array_push($this->consultas, ...$consultas);

        return $this;
    }

    public function conFacturas(Factura ...$facturas): self
    {
        array_push($this->facturas, ...$facturas);

        return $this;
    }

    public function fallarConFuenteNoDisponible(): self
    {
        $this->caida = true;

        return $this;
    }

    public function pendientesPorFacturar(): array
    {
        $this->verificarDisponible();

        return $this->pendientes;
    }

    public function consultasAbiertas(): array
    {
        $this->verificarDisponible();

        return $this->consultas;
    }

    public function facturasSinCuv(): array
    {
        $this->verificarDisponible();

        return array_values(array_filter(
            $this->facturas,
            fn (Factura $f) => ! $f->tieneCuvEnviado(),
        ));
    }

    public function facturasEmitidas(RangoFechas $rango): array
    {
        $this->verificarDisponible();

        return array_values(array_filter(
            $this->facturas,
            fn (Factura $f) => $rango->contiene($f->fechaEmision),
        ));
    }

    private function verificarDisponible(): void
    {
        if ($this->caida) {
            throw FuenteNoDisponible::porFallo();
        }
    }
}
