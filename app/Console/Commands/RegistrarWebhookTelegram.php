<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Canal\CanalNoDisponible;
use App\Infrastructure\Canal\Telegram\CanalTelegram;
use Illuminate\Console\Command;
use Illuminate\Contracts\Container\BindingResolutionException;

/**
 * Registra el webhook en la Bot API con el secreto configurado. Lo usa el
 * usuario al conectar el bot. Nunca imprime el token ni el secreto.
 */
final class RegistrarWebhookTelegram extends Command
{
    protected $signature = 'facturia:telegram:webhook';

    protected $description = 'Registra el webhook de Telegram (secret_token, allowed_updates).';

    /** @var list<string> */
    private const ACTUALIZACIONES_PERMITIDAS = ['message', 'callback_query'];

    public function handle(): int
    {
        $secreto = config('canal.telegram.webhook_secret');
        if (! is_string($secreto) || preg_match('/^[A-Za-z0-9_-]{32,256}$/', $secreto) !== 1) {
            $this->error('TELEGRAM_WEBHOOK_SECRET debe tener entre 32 y 256 caracteres [A-Za-z0-9_-].');

            return self::FAILURE;
        }

        $url = rtrim((string) config('app.url'), '/').'/webhooks/telegram';
        if (! str_starts_with($url, 'https://')) {
            $this->error('APP_URL debe usar https para registrar el webhook.');

            return self::FAILURE;
        }

        try {
            $this->laravel->make(CanalTelegram::class)
                ->registrarWebhook($url, $secreto, self::ACTUALIZACIONES_PERMITIDAS);
        } catch (BindingResolutionException) {
            $this->error('Falta TELEGRAM_BOT_TOKEN.');

            return self::FAILURE;
        } catch (CanalNoDisponible $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Webhook registrado en {$url}.");

        return self::SUCCESS;
    }
}
