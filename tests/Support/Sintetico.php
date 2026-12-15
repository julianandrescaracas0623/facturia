<?php

namespace Tests\Support;

use App\Domain\Compartido\Dinero;
use App\Domain\Consultas\Consulta;
use App\Domain\Eps\Eps;
use App\Domain\Facturacion\EstadoCuv;
use App\Domain\Facturacion\Factura;
use App\Domain\Facturacion\PendienteFacturar;
use DateTimeImmutable;

/**
 * Fábricas de datos 100% ficticios para pruebas. Sin PII ni datos de pacientes:
 * solo códigos genéricos tipo "EPS-A" y "REF-001".
 */
final class Sintetico
{
    public static function eps(string $codigo = 'EPS-A', ?string $nombre = null): Eps
    {
        return new Eps($codigo, $nombre ?? "Entidad {$codigo}");
    }

    public static function pendiente(
        string $referencia = 'REF-001',
        ?Eps $eps = null,
        ?Dinero $valor = null,
        ?DateTimeImmutable $fechaServicio = null,
    ): PendienteFacturar {
        return new PendienteFacturar(
            $referencia,
            $eps ?? self::eps(),
            $valor ?? Dinero::pesos(100_000),
            $fechaServicio ?? new DateTimeImmutable('2026-12-01'),
        );
    }

    public static function consulta(
        string $referencia = 'CON-001',
        ?Eps $eps = null,
        ?DateTimeImmutable $fechaAtencion = null,
    ): Consulta {
        return new Consulta(
            $referencia,
            $eps ?? self::eps(),
            $fechaAtencion ?? new DateTimeImmutable('2026-12-02'),
        );
    }

    public static function factura(
        string $numero = 'FAC-001',
        ?Eps $eps = null,
        ?Dinero $valor = null,
        EstadoCuv $estadoCuv = EstadoCuv::SinEnviar,
        ?DateTimeImmutable $fechaEmision = null,
    ): Factura {
        return new Factura(
            $numero,
            $eps ?? self::eps(),
            $valor ?? Dinero::pesos(250_000),
            $fechaEmision ?? new DateTimeImmutable('2026-12-03'),
            $estadoCuv,
        );
    }
}
