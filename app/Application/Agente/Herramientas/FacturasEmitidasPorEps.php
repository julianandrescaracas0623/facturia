<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Actions\ListarFacturasEmitidas;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\Modelo\DefinicionHerramienta;
use App\Application\SistemaFuente\LimitesConsultaFuente;
use App\Domain\Compartido\Dinero;
use App\Domain\Compartido\RangoFechasInvalido;
use DateTimeZone;

/**
 * RF-02.1: facturas emitidas en un rango, agrupadas por EPS. Sin datos de
 * facturador (RN-07, RF-02.2 retirado). Totales globales de todas las
 * facturas, aun con grupos truncados, para que el LLM no sume.
 */
final readonly class FacturasEmitidasPorEps implements Herramienta
{
    public const NOMBRE = 'facturas_emitidas_por_eps';

    public function __construct(
        private ListarFacturasEmitidas $listar,
        private LimitesAgente $limites,
        private LimitesConsultaFuente $limitesFuente,
    ) {}

    public function definicion(): DefinicionHerramienta
    {
        // Compatible con `strict` (ADR 0010 11.3): sin pattern/format/min*/max*;
        // la validación real es PHP. El tope sale de config (cambia por PR).
        return new DefinicionHerramienta(
            self::NOMBRE,
            'Facturas emitidas entre dos fechas (ambas incluidas), con y sin CUV, agrupadas por EPS, con cantidad y total por EPS y global.',
            [
                'type' => 'object',
                'properties' => [
                    'fecha_inicio' => [
                        'type' => 'string',
                        'description' => 'Fecha inicial incluida, formato AAAA-MM-DD, hora de Colombia.',
                    ],
                    'fecha_fin' => [
                        'type' => 'string',
                        'description' => sprintf(
                            'Fecha final incluida, formato AAAA-MM-DD, hora de Colombia. Máximo %d días en total.',
                            $this->limitesFuente->rangoMaxDias,
                        ),
                    ],
                ],
                'required' => ['fecha_inicio', 'fecha_fin'],
                'additionalProperties' => false,
            ],
        );
    }

    public function ejecutar(array $argumentos): string
    {
        $zona = new DateTimeZone($this->limites->zonaHoraria);
        $rango = ArgumentosRango::leer($argumentos, $zona);

        try {
            $reporte = ($this->listar)($rango);
        } catch (RangoFechasInvalido $e) {
            throw ArgumentosRango::traducir($e);
        }

        $max = $this->limites->maxDetalle;
        $cantidadTotal = 0;
        $totalGlobal = Dinero::cero();
        foreach ($reporte->grupos as $grupo) {
            $cantidadTotal += count($grupo->facturas);
            $totalGlobal = $totalGlobal->sumar($grupo->total);
        }

        $grupos = [];
        foreach (array_slice($reporte->grupos, 0, $this->limites->maxGrupos) as $grupo) {
            $detalle = [];
            foreach (array_slice($grupo->facturas, 0, $max) as $f) {
                $detalle[] = [
                    'numero' => $f->numero,
                    'fecha' => Json::fecha($f->fechaEmision->setTimezone($zona)),
                    ...Json::valor($f->valor),
                ];
            }

            $grupos[] = [
                'eps_codigo' => $grupo->eps->codigo,
                'eps_nombre' => $grupo->eps->nombre,
                'cantidad' => count($grupo->facturas),
                ...Json::total($grupo->total),
                'detalle' => $detalle,
                'detalle_truncado' => count($grupo->facturas) > $max,
            ];
        }

        return Json::codificar([
            'consultado_en' => Json::instante($reporte->consultadoEn, $this->limites->zonaHoraria),
            'rango' => [
                'desde' => Json::fecha($reporte->rango->desde),
                'hasta' => Json::fecha($reporte->rango->hasta),
                'dias' => $reporte->rango->dias(),
            ],
            'cantidad_total' => $cantidadTotal,
            ...Json::total($totalGlobal),
            'grupos' => $grupos,
            'grupos_truncados' => count($reporte->grupos) > $this->limites->maxGrupos,
        ]);
    }
}
