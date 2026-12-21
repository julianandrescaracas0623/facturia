<?php

declare(strict_types=1);

namespace App\Domain\Compartido;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Rango de fechas de calendario con ambos extremos incluidos, en una zona
 * horaria (RF-02.1). `desde` y `hasta` quedan a las 00:00 de esa zona.
 */
final readonly class RangoFechas
{
    private const FORMATO = '/^\d{4}-\d{2}-\d{2}$/D';

    private function __construct(
        public DateTimeImmutable $desde,
        public DateTimeImmutable $hasta,
    ) {
        if ($desde->format('Y-m-d') > $hasta->format('Y-m-d')) {
            throw RangoFechasInvalido::inicioPosteriorAFin();
        }
    }

    /**
     * Exige AAAA-MM-DD exacto y una fecha de calendario real (RF-02.5); luego
     * inicio ≤ fin (RF-02.3).
     *
     * @throws RangoFechasInvalido
     */
    public static function desdeTexto(string $desde, string $hasta, DateTimeZone $zona): self
    {
        return new self(self::fecha($desde, $zona), self::fecha($hasta, $zona));
    }

    /** Días del rango contando ambos extremos (por fechas, inmune a cambios de hora). */
    public function dias(): int
    {
        $utc = new DateTimeZone('UTC');
        $inicio = new DateTimeImmutable($this->desde->format('Y-m-d'), $utc);
        $fin = new DateTimeImmutable($this->hasta->format('Y-m-d'), $utc);

        return (int) $inicio->diff($fin)->days + 1;
    }

    /** El instante, llevado a la zona del rango, cae en uno de sus días. */
    public function contiene(DateTimeImmutable $instante): bool
    {
        $dia = $instante->setTimezone($this->desde->getTimezone())->format('Y-m-d');

        return $dia >= $this->desde->format('Y-m-d') && $dia <= $this->hasta->format('Y-m-d');
    }

    private static function fecha(string $texto, DateTimeZone $zona): DateTimeImmutable
    {
        if (preg_match(self::FORMATO, $texto) !== 1) {
            throw RangoFechasInvalido::formato();
        }

        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $texto, $zona);
        if ($fecha === false || $fecha->format('Y-m-d') !== $texto) {
            throw RangoFechasInvalido::formato();
        }

        return $fecha;
    }
}
