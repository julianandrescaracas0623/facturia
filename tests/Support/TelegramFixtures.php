<?php

namespace Tests\Support;

/**
 * Updates de Telegram 100% inventados (ids y nombres ficticios) en tests/Fixtures/telegram.
 */
final class TelegramFixtures
{
    /** @return array<string, mixed> */
    public static function update(string $nombre, array $reemplazos = []): array
    {
        $update = json_decode(
            file_get_contents(__DIR__."/../Fixtures/telegram/{$nombre}.json"),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        return array_replace_recursive($update, $reemplazos);
    }
}
