<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Actions\ListarPendientesFacturar;
use App\Application\Agente\LimitesAgente;
use App\Application\Agente\Modelo\DefinicionHerramienta;

/**
 * RF-01.1 / RF-01.2: pendientes por facturar agrupados por EPS, con filtro
 * opcional por código de EPS.
 */
final readonly class PendientesPorFacturar implements Herramienta
{
    public const NOMBRE = 'pendientes_por_facturar';

    private const PATRON_CODIGO_EPS = '/^[A-Za-z0-9_-]{1,20}$/D';

    public function __construct(
        private ListarPendientesFacturar $listar,
        private LimitesAgente $limites,
    ) {}

    public function definicion(): DefinicionHerramienta
    {
        return new DefinicionHerramienta(
            self::NOMBRE,
            'Servicios prestados aún no facturados, agrupados por EPS, con cantidad y total. '
                .'Opcionalmente filtra por el código de una EPS.',
            [
                'type' => 'object',
                'properties' => [
                    'codigo_eps' => [
                        'type' => 'string',
                        // Sin `pattern`: no confirmado bajo `strict` (ADR 0010 11.3);
                        // el control es la revalidación de ejecutar().
                        'description' => 'Código de la EPS para filtrar (opcional).',
                    ],
                ],
                'additionalProperties' => false,
            ],
        );
    }

    public function ejecutar(array $argumentos): string
    {
        Json::soloClaves($argumentos, ['codigo_eps']);

        $codigo = null;
        if (array_key_exists('codigo_eps', $argumentos)) {
            $codigo = $argumentos['codigo_eps'];
            if (! is_string($codigo) || preg_match(self::PATRON_CODIGO_EPS, $codigo) !== 1) {
                throw ArgumentosInvalidos::crear();
            }
        }

        $reporte = ($this->listar)($codigo);
        $max = $this->limites->maxDetalle;

        $grupos = [];
        foreach (array_slice($reporte->grupos, 0, $this->limites->maxGrupos) as $grupo) {
            $detalle = [];
            foreach (array_slice($grupo->pendientes, 0, $max) as $p) {
                $detalle[] = [
                    'referencia' => $p->referencia,
                    'fecha' => Json::fecha($p->fechaServicio),
                    ...Json::valor($p->valor),
                ];
            }

            $grupos[] = [
                'eps_codigo' => $grupo->eps->codigo,
                'eps_nombre' => $grupo->eps->nombre,
                'cantidad' => count($grupo->pendientes),
                ...Json::total($grupo->total),
                'detalle' => $detalle,
                'detalle_truncado' => count($grupo->pendientes) > $max,
            ];
        }

        return Json::codificar([
            'consultado_en' => Json::instante($reporte->consultadoEn, $this->limites->zonaHoraria),
            'grupos' => $grupos,
            'grupos_truncados' => count($reporte->grupos) > $this->limites->maxGrupos,
        ]);
    }
}
