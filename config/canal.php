<?php

return [

    /*
    | Adaptador del canal de mensajería (ADR 0009): `telegram` o `memoria`
    | (este último solo en local/testing). Sin valor por defecto: si falta o es
    | desconocido, no se liga ningún canal y no se procesan mensajes (RF-17.3).
    */
    'mensajeria' => env('CANAL_MENSAJERIA'),

    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
    ],

    // Ventana de deduplicación de update_id (RF-11.11).
    'deduplicacion_ttl_s' => 86400,

    // Límite de solicitudes por minuto al webhook.
    'webhook_por_minuto' => 120,

];
