<?php

namespace App\Livewire\Concerns;

use App\Domain\Caja\Actions\CorregirFondoInicial;
use App\Domain\Caja\Consultas\ReporteCaja;
use App\Domain\Reportes\Periodo;
use App\Models\TurnoCaja;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Detalle de un turno (partials/detalle-turno) en la barra superior y en Caja y arqueo / Mi caja, con «Modificar» en el
 * fondo inicial para quien supervisa cajas. Cada pantalla decide qué turnos se pueden ver con turnoVisible(), que se
 * comprueba otra vez en cada petición; CorregirFondoInicial vuelve a validar permiso, alcance y estado.
 */
trait CorrigeFondoInicial
{
    #[Locked]
    public ?int $turnoDetalleId = null;

    public bool $editandoFondo = false;

    public string $fondoNuevo = '';

    abstract private function turnoVisible(int $turnoId): bool;

    public function editarFondo(): void
    {
        $turno = $this->turnoDetalle();

        if ($turno === null || ! $turno->usuarioPuedeCorregirFondo($this->usuarioDelDetalle())) {
            return;
        }

        $this->resetValidation('fondoNuevo');
        $this->fondoNuevo = (string) $turno->monto_apertura;
        $this->editandoFondo = true;
    }

    public function cancelarFondo(): void
    {
        $this->reset('editandoFondo', 'fondoNuevo');
        $this->resetValidation('fondoNuevo');
    }

    public function guardarFondo(CorregirFondoInicial $accion): void
    {
        $turno = $this->turnoDetalle();

        if ($turno === null) {
            $this->cancelarFondo();

            return;
        }

        try {
            $accion->ejecutar($this->usuarioDelDetalle(), $turno, $this->fondoNuevo);
        } catch (ValidationException $e) {
            $this->resetValidation('fondoNuevo');
            $this->addError('fondoNuevo', array_values($e->errors())[0][0]);

            return;
        }

        $this->cancelarFondo();
        $this->dispatch('turno-modificado');
    }

    private function mostrarDetalle(?int $turnoId): void
    {
        $this->cancelarFondo();
        $this->turnoDetalleId = $turnoId;
    }

    private function turnoDetalle(): ?TurnoCaja
    {
        return $this->turnoDetalleId !== null && $this->turnoVisible($this->turnoDetalleId)
            ? TurnoCaja::withoutGlobalScopes()->where('empresa_id', $this->usuarioDelDetalle()->empresa_id)
                ->with(['caja', 'sucursal', 'usuarioApertura', 'usuarioCierre', 'participantes.usuario'])
                ->find($this->turnoDetalleId)
            : null;
    }

    /**
     * Variables de la vista partials/detalle-turno.
     *
     * @return array<string, mixed>
     */
    private function datosDetalle(): array
    {
        $turno = $this->turnoDetalle();

        return [
            'zona' => Periodo::zona(),
            'turnoDetalle' => $turno,
            'arqueoDetalle' => $turno?->calcularArqueo(),
            'cambiosFondo' => $turno === null ? [] : ReporteCaja::cambiosDeFondo($turno),
            'puedeCorregirFondo' => $turno !== null && $turno->usuarioPuedeCorregirFondo($this->usuarioDelDetalle()),
        ];
    }

    private function usuarioDelDetalle(): User
    {
        /** @var User */
        return Auth::user();
    }
}
