<?php

namespace App\Livewire\Concerns;

use App\Domain\Inventario\Actions\CorregirStockNegativo;
use App\Domain\Inventario\LibroLotes;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Modal «Corregir stock» de Productos y de Materias primas para un saldo negativo: se escribe cuántos hay y el servidor
 * calcula el ajuste (CorregirStockNegativo, que vuelve a validar permiso, empresa, sucursal y saldo). Si el producto se
 * lleva por lote, pide también el lote de lo contado. El componente aporta actor() y avisar() (MuestraAvisos).
 */
trait CorrigeStockNegativo
{
    #[Locked]
    public ?int $corregirProductoId = null;

    #[Locked]
    public ?int $corregirSucursalId = null;

    /** Saldo que se mostró al abrir la ventana: la diferencia se calcula sobre él. */
    #[Locked]
    public string $corregirSaldo = '0';

    #[Locked]
    public string $corregirClave = '';

    public string $contado = '';

    public string $notaConteo = '';

    public string $loteConteo = '';

    public string $vencimientoConteo = '';

    public function corregirStock(int $productoId, int $sucursalId): void
    {
        $this->authorize('create', OperacionInventario::class);

        // Los scopes de empresa impiden abrirlo con un producto o una sucursal ajenos.
        if (! $this->actor()->alcanzaSucursal($sucursalId) || ! Sucursal::query()->whereKey($sucursalId)->exists()
            || ! Producto::query()->whereKey($productoId)->exists()) {
            return;
        }

        $this->corregirProductoId = $productoId;
        $this->corregirSucursalId = $sucursalId;
        $this->corregirSaldo = $this->saldoPorCorregir();

        if (Decimal::comparar($this->corregirSaldo, '0') >= 0) {
            $this->cerrarCorreccion();

            return;
        }

        $this->resetValidation(['contado', 'nota', 'lote', 'vencimiento', 'lineas', 'sucursal_id']);
        $this->corregirClave = (string) Str::uuid();
        $this->reset('contado', 'loteConteo', 'vencimientoConteo');
        $this->notaConteo = __('Conteo físico');
    }

    public function cerrarCorreccion(): void
    {
        $this->reset('corregirProductoId', 'corregirSucursalId', 'corregirSaldo', 'corregirClave', 'contado', 'notaConteo', 'loteConteo', 'vencimientoConteo');
        $this->resetValidation(['contado', 'nota', 'lote', 'vencimiento', 'lineas', 'sucursal_id']);
    }

    public function guardarCorreccion(CorregirStockNegativo $accion): void
    {
        if ($this->corregirProductoId === null) {
            return;
        }

        try {
            $operacion = $accion->ejecutar($this->actor(), [
                'sucursal_id' => $this->corregirSucursalId,
                'producto_id' => $this->corregirProductoId,
                'saldo_visto' => $this->corregirSaldo,
                'contado' => trim($this->contado),
                'nota' => $this->notaConteo,
                'lote' => $this->loteConteo,
                'vencimiento' => $this->vencimientoConteo,
                'clave' => $this->corregirClave,
            ]);
        } catch (ValidationException $e) {
            // Si otra venta movió el saldo, la ventana muestra ya el nuevo para volver a guardar.
            $this->corregirSaldo = $this->saldoPorCorregir();

            throw $e;
        }

        $this->cerrarCorreccion();
        $this->avisar(__('Stock corregido con el ajuste :codigo.', ['codigo' => $operacion->codigo()]));
    }

    /**
     * Datos de la ventana abierta; null si está cerrada. `ajuste` es lo que se sumará, solo para mostrar.
     *
     * @return array{producto: Producto, sucursal: string, ajuste: string|null, pideLote: bool}|null
     */
    protected function correccionAbierta(): ?array
    {
        $producto = $this->corregirProductoId === null ? null
            : Producto::query()->with('unidad:id,abreviatura')->find($this->corregirProductoId);

        if ($producto === null) {
            return null;
        }

        $contado = Decimal::normalizar(trim($this->contado), Decimal::ESCALA_CANTIDAD);

        return [
            'producto' => $producto,
            'sucursal' => (string) Sucursal::query()->whereKey($this->corregirSucursalId)->value('nombre'),
            'ajuste' => $contado === null || Decimal::comparar($contado, '0') < 0 ? null : Decimal::restar($contado, $this->corregirSaldo),
            // Lo contado entra a un lote; si no hay nada, solo se salda lo que faltaba.
            'pideLote' => $contado !== null && Decimal::comparar($contado, '0') > 0
                && app(LibroLotes::class)->productosConLote((int) $producto->empresa_id, [$producto->id]) !== [],
        ];
    }

    private function saldoPorCorregir(): string
    {
        return (string) (DB::table('stock_niveles')->where('empresa_id', $this->actor()->empresa_id)
            ->where('sucursal_id', $this->corregirSucursalId)->where('producto_id', $this->corregirProductoId)->value('cantidad') ?? '0');
    }
}
