<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Actions\ListarFacturasSinCuv;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\Modelo\DefinicionHerramienta;
use App\Domain\Compartido\Dinero;

/**
 * RF-04.1: facturas sin envío de CUV agrupadas por EPS.
 */
final readonly class FacturasSinCuv implements Herramienta
{
    public const NOMBRE = 'facturas_sin_cuv';

    public function __construct(
        private ListarFacturasSinCuv $listar,
        private LimitesAgente $limites,
    ) {}

    public function definicion(): DefinicionHerramienta
    {
        return new DefinicionHerramienta(
            self::NOMBRE,
            'Facturas emitidas que aún no tienen el CUV enviado, agrupadas por EPS, con cantidad y total.',
            ['type' => 'object', 'additionalProperties' => false],
        );
    }

    public function ejecutar(array $argumentos): string
    {
        Json::soloClaves($argumentos, []);

        $reporte = ($this->listar)();
        $max = $this->limites->maxDetalle;

        $grupos = [];
        foreach (array_slice($reporte->grupos, 0, $this->limites->maxGrupos) as $grupo) {
            $total = Dinero::cero();
            foreach ($grupo->facturas as $f) {
                $total = $total->sumar($f->valor);
            }

            $detalle = [];
            foreach (array_slice($grupo->facturas, 0, $max) as $f) {
                $detalle[] = [
                    'numero' => $f->numero,
                    'fecha' => Json::fecha($f->fechaEmision),
                    ...Json::valor($f->valor),
                ];
            }

            $grupos[] = [
                'eps_codigo' => $grupo->eps->codigo,
                'eps_nombre' => $grupo->eps->nombre,
                'cantidad' => count($grupo->facturas),
                ...Json::total($total),
                'detalle' => $detalle,
                'detalle_truncado' => count($grupo->facturas) > $max,
            ];
        }

        return Json::codificar([
            'consultado_en' => Json::instante($reporte->consultadoEn, $this->limites->zonaHoraria),
            'grupos' => $grupos,
            'grupos_truncados' => count($reporte->grupos) > $this->limites->maxGrupos,
        ]);
    }
}
