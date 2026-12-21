<?php

declare(strict_types=1);

namespace App\Infrastructure\Canal\Telegram;

/**
 * Verifica la cabecera X-Telegram-Bot-Api-Secret-Token (RF-11.1).
 * Comparación en tiempo constante; sin secreto configurado rechaza todo.
 */
final readonly class VerificadorSecreto
{
    public function __construct(#[\SensitiveParameter] private ?string $secretoConfigurado) {}

    public function esValido(#[\SensitiveParameter] ?string $recibido): bool
    {
        if ($this->secretoConfigurado === null || $this->secretoConfigurado === '' || $recibido === null) {
            return false;
        }

        return hash_equals($this->secretoConfigurado, $recibido);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['secretoConfigurado' => '[oculto]'];
    }
}
