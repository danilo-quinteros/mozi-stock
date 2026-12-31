<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * «Compras MT» (Producción): las mismas pantallas de Compras limitadas a materias primas con ?materia_prima=1. El
 * parámetro se conserva al pasar de una a otra para volver siempre a Compras MT. Solo con Producción
 * (ESPECIFICACION_PRODUCCION.md § 4.2); sin ella se ignora y son las compras normales.
 */
trait ComprasDeMateriaPrima
{
    #[Locked]
    public bool $soloMateriaPrima = false;

    protected function detectarMateriaPrima(): void
    {
        $this->soloMateriaPrima = request()->boolean('materia_prima') && Gate::allows('usar-produccion');
    }

    /**
     * Parámetros para enlazar con otra pantalla de compras sin salir de Compras MT.
     *
     * @return array<string, int>
     */
    public function parametrosCompras(): array
    {
        return $this->soloMateriaPrima ? ['materia_prima' => 1] : [];
    }
}
