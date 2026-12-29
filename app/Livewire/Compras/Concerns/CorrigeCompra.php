<?php

namespace App\Livewire\Compras\Concerns;

use App\Domain\Compras\Actions\AnularCompra;
use App\Domain\Inventario\DatosLote;
use App\Models\Compra;
use App\Models\CompraItem;
use App\Models\Proveedor;
use App\Support\Decimal;
use App\Support\MotivoAnulacion;
use Livewire\Attributes\Locked;

/**
 * «Corregir» en Nueva compra (29/12/2026): con ?corrige=ID la pantalla se abre llenada con esa compra. Salir sin
 * confirmar no cambia nada; al confirmar, CorregirCompra registra la corregida y anula la equivocada a la vez.
 */
trait CorrigeCompra
{
    /** Compra equivocada que se reemplaza. */
    #[Locked]
    public ?int $corrigeId = null;

    public string $motivo = '';

    public function mountCorrigeCompra(): void
    {
        $id = request()->query('corrige');

        if (! is_string($id) || ! ctype_digit($id)) {
            return;
        }

        $compra = Compra::query()->with(['items.lote', 'cuentaPagar', 'reemplazo'])->findOrFail((int) $id);
        $this->authorize('anular', $compra);

        if (($impedimento = AnularCompra::impedimento($compra)) !== null) {
            session()->flash('aviso', $impedimento);
            $this->redirectRoute('compras.ver', $compra, navigate: false);

            return;
        }

        $this->corrigeId = $compra->id;
        $this->sucursal_id = (string) $compra->sucursal_id;
        $this->proveedor_id = $compra->proveedor_id !== null && Proveedor::query()->whereKey($compra->proveedor_id)->where('activo', true)->exists()
            ? (string) $compra->proveedor_id : null;
        $this->referencia = (string) $compra->referencia;
        $this->condicion = $compra->condicion;
        $this->pagado = $compra->condicion === 'parcial' ? $compra->pagado : '';
        $this->vencimiento = (string) $compra->vencimiento?->format('Y-m-d');
        $this->metodo = $compra->metodo->value ?? 'efectivo';

        if ($this->metodo === 'mixto') {
            $this->efectivo = $compra->monto_efectivo;
            $this->electronico = $compra->monto_electronico;
        }

        $this->lineas = array_values($compra->items->map(fn (CompraItem $item): array => [
            'cantidad' => Decimal::simple($item->cantidad),
            'costo' => Decimal::sinCeros($item->costo_unitario),
            'lote' => (string) $item->lote?->numero,
            'vencimiento' => $item->lote?->vencimiento === null ? '' : DatosLote::formatear($item->lote->vencimiento->format('Y-m-d')),
        ] + $this->nuevaLinea($item->producto_id))->all());

        // El dinero vuelve y sale por donde se pagó: el mismo turno si sigue abierto o fuera de caja.
        unset($this->opcionesCaja);
        $this->elegirCajaPorDefecto();
        $pagadoPor = $compra->pago_externo ? 'externo' : (string) $compra->turno_caja_id;

        if (array_key_exists($pagadoPor, $this->opcionesCaja())) {
            $this->caja = $pagadoPor;
        }
    }

    protected function equivocada(): ?Compra
    {
        return $this->corrigeId === null ? null : Compra::query()->with('items')->findOrFail($this->corrigeId);
    }

    /** El motivo se pide al revisar; CorregirCompra lo vuelve a validar. */
    protected function revisarMotivo(): void
    {
        if ($this->corrigeId !== null) {
            MotivoAnulacion::validar($this->motivo);
        }
    }
}
