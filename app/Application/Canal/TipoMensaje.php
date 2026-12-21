<?php

declare(strict_types=1);

namespace App\Application\Canal;

enum TipoMensaje: string
{
    case Texto = 'texto';
    case Voz = 'voz';
    case Foto = 'foto';
    case Documento = 'documento';
    case NoSoportado = 'no_soportado';
}
