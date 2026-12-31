<?php

namespace App\Livewire\Compras;

use App\Domain\Compras\Actions\AnularCompra;
use App\Livewire\Concerns\ComprasDeMateriaPrima;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Compra;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Compra registrada: detalle inmutable, pago y operación de inventario que generó. Con compras.corregir se puede
 * corregir (Nueva compra llenada) o anular (modal compartido Cuentas\Anular).
 */
class Detalle extends Component
{
    use ComprasDeMateriaPrima, MuestraAvisos;

    #[Locked]
    public int $compraId;

    public function mount(Compra $compra): void
    {
        $this->authorize('view', $compra);
        $this->compraId = $compra->id;
        $this->detectarMateriaPrima();

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function render(): View
    {
        $compra = Compra::query()
            ->with(['items.lote', 'sucursal:id,nombre', 'proveedor:id,nombre,documento,telefono', 'usuario:id,name', 'operacion', 'cuentaPagar', 'corrige:id,numero', 'reemplazo:id,numero,corrige_compra_id', 'anuladoPor:id,name'])
            ->findOrFail($this->compraId);

        $puedeCorregir = ! $compra->estaAnulado() && Gate::allows('anular', $compra);

        return view('livewire.compras.detalle', [
            'compra' => $compra,
            'puedeCorregir' => $puedeCorregir,
            'impedimento' => $puedeCorregir ? AnularCompra::impedimento($compra) : null,
        ])->title($compra->codigo());
    }
}
