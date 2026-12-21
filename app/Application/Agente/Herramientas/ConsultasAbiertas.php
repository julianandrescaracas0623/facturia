<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Actions\ListarConsultasAbiertas;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\Modelo\DefinicionHerramienta;

/**
 * RF-03.1: consultas abiertas en la fuente (solo lectura; cerrar no existe).
 */
final readonly class ConsultasAbiertas implements Herramienta
{
    public const NOMBRE = 'consultas_abiertas';

    public function __construct(
        private ListarConsultasAbiertas $listar,
        private LimitesAgente $limites,
    ) {}

    public function definicion(): DefinicionHerramienta
    {
        return new DefinicionHerramienta(
            self::NOMBRE,
            'Consultas (atenciones) que siguen abiertas en el sistema clínico, con su referencia, EPS y fecha de atención.',
            ['type' => 'object', 'additionalProperties' => false],
        );
    }

    public function ejecutar(array $argumentos): string
    {
        Json::soloClaves($argumentos, []);

        $reporte = ($this->listar)();
        $max = $this->limites->maxDetalle;

        $consultas = [];
        foreach (array_slice($reporte->consultas, 0, $max) as $c) {
            $consultas[] = [
                'referencia' => $c->referencia,
                'eps_codigo' => $c->eps->codigo,
                'eps_nombre' => $c->eps->nombre,
                'fecha' => Json::fecha($c->fechaAtencion),
            ];
        }

        return Json::codificar([
            'consultado_en' => Json::instante($reporte->consultadoEn, $this->limites->zonaHoraria),
            'cantidad' => count($reporte->consultas),
            'consultas' => $consultas,
            'detalle_truncado' => count($reporte->consultas) > $max,
        ]);
    }
}
