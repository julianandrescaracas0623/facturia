<?php

declare(strict_types=1);

namespace App\Application\Agente\Modelo;

final readonly class RespuestaModelo
{
    /**
     * @param  list<Bloque>  $bloques
     */
    public function __construct(
        public array $bloques,
        public MotivoParada $motivo,
    ) {}

    /** Texto concatenado de los bloques de texto. */
    public function texto(): string
    {
        $partes = [];
        foreach ($this->bloques as $bloque) {
            if ($bloque instanceof BloqueTexto) {
                $partes[] = $bloque->texto;
            }
        }

        return trim(implode("\n", $partes));
    }

    /** @return list<LlamadaHerramienta> */
    public function llamadas(): array
    {
        return array_values(array_filter(
            $this->bloques,
            fn (Bloque $b) => $b instanceof LlamadaHerramienta,
        ));
    }
}
