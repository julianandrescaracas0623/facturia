<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

use RuntimeException;

/**
 * El proveedor LLM no respondió o falló (RF-06.9). Mensaje genérico y **sin
 * encadenar** la excepción original: puede traer cabeceras con la API key o el
 * cuerpo enviado (ADR 0010 punto 1).
 */
final class ModeloNoDisponible extends RuntimeException
{
    public static function porFallo(): self
    {
        return new self('El servicio de IA no está disponible.');
    }
}
