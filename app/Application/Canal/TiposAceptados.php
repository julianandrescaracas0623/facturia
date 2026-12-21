<?php

declare(strict_types=1);

namespace App\Application\Canal;

/**
 * Regla RF-11.9: tipos de mensaje aceptados. Lista fija, no configurable.
 */
final class TiposAceptados
{
    /** @var list<string> */
    private const EXTENSIONES_DOCUMENTO = ['pdf', 'xlsx', 'csv'];

    public const AVISO = 'Solo puedo recibir texto, notas de voz, fotos y documentos PDF, XLSX o CSV.';

    public static function acepta(MensajeEntrante $mensaje): bool
    {
        return match ($mensaje->tipo) {
            TipoMensaje::Texto, TipoMensaje::Voz, TipoMensaje::Foto => true,
            TipoMensaje::Documento => self::documentoAceptado($mensaje->archivo?->nombre),
            TipoMensaje::NoSoportado => false,
        };
    }

    private static function documentoAceptado(?string $nombre): bool
    {
        if ($nombre === null || ! str_contains($nombre, '.')) {
            return false;
        }

        // Solo cuenta la extensión final: "factura.pdf.exe" no pasa.
        $extension = strtolower(substr($nombre, strrpos($nombre, '.') + 1));

        return in_array($extension, self::EXTENSIONES_DOCUMENTO, true);
    }
}
