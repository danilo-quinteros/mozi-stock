<?php

namespace App\Livewire\Inventario;

use App\Domain\Inventario\Consultas\TrazabilidadLote as Consulta;
use App\Domain\Inventario\DatosLote;
use App\Livewire\Concerns\MuestraAvisos;
use App\Livewire\Concerns\RegularizaLotes;
use App\Models\Lote;
use App\Models\OperacionInventario;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Trazabilidad de un lote (ESPECIFICACION_LOTES_Y_VENCIMIENTOS.md § 4): stock actual por sucursal y cada movimiento con
 * su documento. El lote se busca con el EmpresaScope, así que el de otra empresa responde 404 aunque se cambie el id
 * de la URL; misma Policy que el historial de inventario (§ 8).
 *
 * Si es el lote «Sin lote (regularización)», cada sucursal con stock ofrece «Regularizar» (RegularizaLotes, el mismo
 * modal y la misma acción que Vencimientos → Sin fecha).
 */
#[Title('Trazabilidad de lote')]
class TrazabilidadLote extends Component
{
    use MuestraAvisos, RegularizaLotes, WithPagination;

    #[Locked]
    public int $loteId;

    public function mount(Lote $lote): void
    {
        $this->authorize('analizar-lotes');
        $this->loteId = $lote->id;
    }

    public function render(): View
    {
        $empresaId = (int) $this->actor()->empresa_id;
        $lote = Lote::query()->with('producto.unidad:id,abreviatura')->findOrFail($this->loteId);
        $vencimiento = $lote->vencimiento?->format('Y-m-d');
        $stock = Consulta::stock($empresaId, $lote->id);

        return view('livewire.inventario.trazabilidad-lote', [
            'lote' => $lote,
            'datos' => [
                'id' => $lote->id, 'numero' => $lote->numero, 'vencimiento' => $vencimiento,
                // Solo «Sin lote» puede estar bajo cero (vendido o usado sin stock registrado): basta una sucursal.
                'regularizacion' => $lote->es_regularizacion, 'cantidad' => (string) (collect($stock)->first(fn (object $f): bool => Decimal::comparar((string) $f->cantidad, '0') < 0)->cantidad ?? '0'), 'vencido' => DatosLote::vencido($vencimiento),
                'sin_stock' => $stock === [],
            ],
            'producto' => $lote->producto->nombre,
            'stock' => $stock,
            'movimientos' => Consulta::movimientos($empresaId, $lote->id)->paginate(30),
            'puedeRegularizar' => $lote->es_regularizacion && $lote->producto->controla_vencimiento
                && Gate::forUser($this->actor())->allows('create', OperacionInventario::class),
            'regularizando' => $this->regularizando(),
        ]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
