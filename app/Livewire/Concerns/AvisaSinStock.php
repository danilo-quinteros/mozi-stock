<?php

namespace App\Livewire\Concerns;

use App\Domain\Ventas\VentaSinStock;
use App\Models\Producto;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Aviso «Vas a vender sin stock registrado» del POS y de Pedidos y ventas: uno solo por venta, con todos los productos
 * que quedarían en negativo. La lista la calcula y la fija el servidor (Locked) y es lo único que se autoriza al
 * confirmar: si mientras tanto falta otro producto, ConfirmarVenta rechaza la venta y el aviso se vuelve a mostrar.
 *
 * Se usa junto con CapturaProductos, que aporta las líneas y datosDeLineas().
 */
trait AvisaSinStock
{
    /**
     * Productos del aviso abierto; vacío si no hay aviso.
     *
     * @var list<array{id: int, nombre: string, hay: string, vendes: string, quedara: string}>
     */
    #[Locked]
    public array $productosSinStock = [];

    /** Interruptor de la empresa y permiso del usuario; se consulta una vez por petición. */
    private ?bool $puedeSinStock = null;

    public function cerrarAvisoSinStock(): void
    {
        $this->productosSinStock = [];
    }

    protected function puedeVenderSinStock(): bool
    {
        /** @var User $actor */
        $actor = Auth::user();

        return $this->puedeSinStock ??= app(VentaSinStock::class)->permitida($actor);
    }

    /** Si este usuario puede vender el producto aunque no alcance el stock registrado. */
    protected function admiteSinStock(?Producto $producto): bool
    {
        return $producto !== null && $this->puedeVenderSinStock() && app(VentaSinStock::class)->admite($producto);
    }

    /**
     * Productos de la venta que quedarían en negativo, sumando las líneas repetidas. Vacío si nada falta o si algo de
     * lo que falta no se puede vender sin stock: ahí no hay nada que confirmar y la venta se rechaza como siempre.
     *
     * @return list<array{id: int, nombre: string, hay: string, vendes: string, quedara: string}>
     */
    protected function faltantesPorConfirmar(?int $sucursalId): array
    {
        if ($sucursalId === null || ! $this->puedeVenderSinStock()) {
            return [];
        }

        $datos = $this->datosDeLineas($sucursalId, vendible: true);
        $vendidas = [];

        foreach ($this->lineas as $linea) {
            $cantidad = Decimal::normalizar((string) $linea['cantidad'], Decimal::ESCALA_CANTIDAD);
            $vendidas[$linea['id']] = Decimal::sumar($vendidas[$linea['id']] ?? '0', $cantidad ?? '0');
        }

        $faltan = [];

        foreach ($vendidas as $productoId => $cantidad) {
            $producto = $datos['productos']->get($productoId);
            $hay = $datos['stock'][$productoId] ?? '0';

            if ($producto === null || ! $producto->controla_stock || Decimal::comparar($hay, $cantidad) >= 0) {
                continue;
            }

            if (! $this->admiteSinStock($producto)) {
                return [];
            }

            $faltan[] = [
                'id' => (int) $producto->id, 'nombre' => $producto->nombre, 'hay' => $hay,
                'vendes' => $cantidad, 'quedara' => Decimal::restar($hay, $cantidad),
            ];
        }

        return $faltan;
    }
}
