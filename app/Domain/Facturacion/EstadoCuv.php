<?php

declare(strict_types=1);

namespace App\Domain\Facturacion;

enum EstadoCuv: string
{
    case SinEnviar = 'sin_enviar';
    case Enviado = 'enviado';
}
