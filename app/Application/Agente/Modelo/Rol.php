<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

enum Rol: string
{
    case Usuario = 'usuario';
    case Asistente = 'asistente';
}
