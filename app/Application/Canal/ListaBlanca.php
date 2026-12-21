<?php

declare(strict_types=1);

namespace App\Application\Canal;

interface ListaBlanca
{
    /**
     * Id del usuario del panel vinculado al par (canal, identidad), o null si
     * no está autorizado (RF-11.2, RF-17.5).
     */
    public function usuarioAutorizado(Canal $canal, string $identidad): ?int;
}
