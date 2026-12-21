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

    // Límite por minuto e IP para peticiones al webhook SIN secreto válido.
    'webhook_por_minuto' => 120,

    // Límite por minuto e identidad (message.chat.id) tras verificar el
    // secreto: todo el tráfico legítimo llega desde las IP de Telegram, así que
    // un límite por IP dejaría que un extraño agote el cupo de los autorizados.
    'webhook_por_identidad_por_minuto' => 30,

    // Botón "Reintentar" ante fuente no disponible (RF-00.6, ADR 0011): un solo
    // uso, solo el último ofrecido a la identidad, con esta vigencia.
    'reintento' => [
        'vigencia_min' => 10,
    ],

    'mensajes' => [
        'boton_vencido' => 'Ese botón ya no está vigente. Escríbeme de nuevo tu consulta.',
    ],

];
