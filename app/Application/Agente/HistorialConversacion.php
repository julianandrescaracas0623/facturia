<?php

declare(strict_types=1);

namespace App\Application\Agente;

use App\Application\Canal\Canal;
use DateTimeImmutable;

/**
 * Historial de conversación e idempotencia por mensaje (ADR 0010 puntos 7 y 8).
 * Guarda solo texto ya filtrado; nunca resultados de herramientas.
 */
interface HistorialConversacion
{
    public function buscar(Canal $canal, string $identidad, string $idMensaje): ?TurnoRegistrado;

    /**
     * Últimos `$max` intercambios entregados de (canal, identidad) creados
     * después de `$desde`, del más antiguo al más reciente.
     *
     * @return list<TurnoRegistrado>
     */
    public function recientes(Canal $canal, string $identidad, int $max, DateTimeImmutable $desde): array;

    /**
     * Reclama el turno con la restricción única (canal, identidad, idMensaje).
     *
     * @return bool false si otra ejecución ya lo había registrado.
     */
    public function registrar(
        Canal $canal,
        string $identidad,
        string $idMensaje,
        string $pregunta,
        string $respuesta,
        DateTimeImmutable $creadoEn,
    ): bool;

    public function marcarEntregado(Canal $canal, string $identidad, string $idMensaje, DateTimeImmutable $entregadoEn): void;
}
