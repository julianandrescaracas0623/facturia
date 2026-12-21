<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Canal de mensajería (ADR 0009). Forma parte de la clave de la lista blanca
 * junto con la identidad (RF-17.5). `whatsapp` está reservado, sin adaptador.
 */
enum Canal: string
{
    case Telegram = 'telegram';
    case Whatsapp = 'whatsapp';
}
