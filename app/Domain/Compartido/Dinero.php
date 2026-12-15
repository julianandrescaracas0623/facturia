<?php

declare(strict_types=1);

namespace App\Domain\Compartido;

/**
 * Valor monetario en COP expresado en centavos enteros (ADR 0004).
 * Aritmética entera exacta: nunca float.
 */
final readonly class Dinero
{
    private function __construct(public int $centavos) {}

    public static function pesos(int $pesos): self
    {
        return new self($pesos * 100);
    }

    public static function centavos(int $centavos): self
    {
        return new self($centavos);
    }

    public static function cero(): self
    {
        return new self(0);
    }

    public function sumar(self $otro): self
    {
        return new self($this->centavos + $otro->centavos);
    }

    public function esIgualA(self $otro): bool
    {
        return $this->centavos === $otro->centavos;
    }
}
