<?php

namespace App\Livewire\Empresa;

use App\Domain\Tenancy\Actions\ActualizarEmpresa;
use App\Domain\Tenancy\Actions\CambiarProducirSinStock;
use App\Domain\Tenancy\Actions\CambiarVenderSinStock;
use App\Domain\Tenancy\Actions\CambiarVenderSinStockLotes;
use App\Domain\Tenancy\DatosEmpresa;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Configuración')]
class Configuracion extends Component
{
    use MuestraAvisos;

    /** Solo el formulario, dentro del popup de la guía de configuración del Inicio. */
    #[Locked]
    public bool $embebido = false;

    public string $nombre = '';

    public string $razon_social = '';

    public string $email = '';

    public string $telefono = '';

    public string $nit = '';

    public function mount(): void
    {
        $empresa = $this->empresa();
        $this->authorize('update', $empresa);
        $this->nombre = $empresa->nombre;
        $this->razon_social = (string) $empresa->razon_social;
        $this->email = (string) $empresa->email;
        $this->telefono = (string) $empresa->telefono;
        $this->nit = (string) $empresa->nit;
    }

    public function guardar(ActualizarEmpresa $accion): void
    {
        $datos = $this->validate(DatosEmpresa::reglas(), [], DatosEmpresa::atributos());
        $accion->ejecutar($this->actor(), $this->empresa(), DatosEmpresa::normalizar($datos));
        $this->avisar(__('Datos de la empresa guardados.'));
    }

    /**
     * Interruptor «Permitir vender sin stock registrado». Recibe el valor final, no «alternar»: un doble clic no lo
     * devuelve a como estaba.
     */
    public function cambiarVenderSinStock(CambiarVenderSinStock $accion, bool $permitir): void
    {
        if (! $accion->ejecutar($this->actor(), $this->empresa(), $permitir)) {
            return;
        }

        $this->avisar($permitir
            ? __('Ahora se puede vender sin stock registrado. Los administradores ya pueden; al resto dale el permiso «Vender sin stock» en Roles.')
            : __('Ya no se puede vender sin stock registrado.'));
    }

    /** Casilla «También los productos con lote y vencimiento», debajo de la anterior. También recibe el valor final. */
    public function cambiarVenderSinStockLotes(CambiarVenderSinStockLotes $accion, bool $permitir): void
    {
        if (! $accion->ejecutar($this->actor(), $this->empresa(), $permitir)) {
            return;
        }

        $this->avisar($permitir
            ? __('Ahora también se pueden vender sin stock los productos con lote y vencimiento. Lo que falte queda «Sin lote».')
            : __('Los productos con lote y vencimiento vuelven a necesitar stock para venderse.'));
    }

    /** Interruptor «Permitir producir sin stock registrado», aparte del de ventas. También recibe el valor final. */
    public function cambiarProducirSinStock(CambiarProducirSinStock $accion, bool $permitir): void
    {
        if (! $accion->ejecutar($this->actor(), $this->empresa(), $permitir)) {
            return;
        }

        $this->avisar($permitir
            ? __('Ahora se puede producir sin stock registrado. Lo autoriza quien tiene el permiso «Producción».')
            : __('Ya no se puede producir sin stock registrado.'));
    }

    public function render(): View
    {
        return view('livewire.empresa.configuracion', ['empresa' => $this->empresa()]);
    }

    /**
     * Siempre la empresa del usuario autenticado; no se recibe ningún ID del navegador.
     */
    private function empresa(): Empresa
    {
        return Empresa::query()->findOrFail($this->actor()->empresa_id);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
