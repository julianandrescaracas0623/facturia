<?php

declare(strict_types=1);

namespace App\Application\Agente\Herramientas;

use App\Application\Agente\Modelo\DefinicionHerramienta;
use App\Application\Agente\Modelo\LlamadaHerramienta;
use App\Application\Agente\Modelo\ResultadoHerramienta;
use App\Application\SistemaFuente\FuenteNoDisponible;
use InvalidArgumentException;

/**
 * Lista cerrada de herramientas (RF-06.5). Se reciben por constructor,
 * enumeradas en código por el provider: agregar una exige un PR.
 */
final readonly class CatalogoHerramientas
{
    public const ERROR_DESCONOCIDA = 'La herramienta solicitada no existe. Usa solo las herramientas disponibles.';

    public const ERROR_ARGUMENTOS = 'Los argumentos no son válidos para esta herramienta. No se ejecutó la consulta.';

    /** @var array<string, Herramienta> */
    private array $herramientas;

    public function __construct(Herramienta ...$herramientas)
    {
        $porNombre = [];
        foreach ($herramientas as $herramienta) {
            $nombre = $herramienta->definicion()->nombre;
            if (isset($porNombre[$nombre])) {
                throw new InvalidArgumentException('Herramienta duplicada en el catálogo.');
            }
            $porNombre[$nombre] = $herramienta;
        }
        $this->herramientas = $porNombre;
    }

    /** @return list<DefinicionHerramienta> */
    public function definiciones(): array
    {
        return array_values(array_map(fn (Herramienta $h) => $h->definicion(), $this->herramientas));
    }

    public function existe(string $nombre): bool
    {
        return isset($this->herramientas[$nombre]);
    }

    /**
     * Desconocida o con argumentos inválidos → resultado de error genérico, sin
     * ejecutar nada ni repetir lo recibido (RF-06.2). Validación de negocio
     * rechazada → su mensaje fijo como error (RF-02.3/.5/.6).
     *
     * @throws FuenteNoDisponible se propaga: el agente corta el turno (RF-00.2).
     */
    public function ejecutar(LlamadaHerramienta $llamada): ResultadoHerramienta
    {
        $herramienta = $this->herramientas[$llamada->nombre] ?? null;
        if ($herramienta === null) {
            return new ResultadoHerramienta($llamada->id, self::ERROR_DESCONOCIDA, esError: true);
        }

        try {
            return new ResultadoHerramienta($llamada->id, $herramienta->ejecutar($llamada->argumentos));
        } catch (ArgumentosInvalidos) {
            return new ResultadoHerramienta($llamada->id, self::ERROR_ARGUMENTOS, esError: true);
        } catch (ValidacionRechazada $e) {
            // Mensaje fijo (sin eco de la entrada) para que Radi explique el motivo.
            return new ResultadoHerramienta($llamada->id, $e->getMessage(), esError: true);
        }
    }
}
