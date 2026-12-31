<?php

namespace App\Livewire\Concerns;

use App\Domain\Inventario\LibroLotes;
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
 * Si la sucursal tiene unidades vencidas de un producto con lote, el aviso las dice: no se descuentan, pero quien vende
 * tiene que revisar la fecha de lo que entrega.
 *
 * Se usa junto con CapturaProductos, que aporta las líneas y datosDeLineas().
 */
trait AvisaSinStock
{
    /**
     * Productos del aviso abierto; vacío si no hay aviso.
     *
     * @var list<array{id: int, nombre: string, hay: string, vendes: string, quedara: string, conLote: bool, vencidas: string|null}>
     */
    #[Locked]
    public array $productosSinStock = [];

    /** Interruptor de la empresa y permiso del usuario; se consulta una vez por petición. */
    private ?bool $puedeSinStock = null;

    /** Lo mismo para los productos que se llevan por lote; solo se consulta si hay alguno. */
    private ?bool $puedeSinStockLotes = null;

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
        return $producto !== null && $this->puedeVenderSinStock()
            && app(VentaSinStock::class)->admite($producto, (bool) $producto->controla_vencimiento && $this->puedeVenderLotesSinStock());
    }

    private function puedeVenderLotesSinStock(): bool
    {
        /** @var User $actor */
        $actor = Auth::user();

        return $this->puedeSinStockLotes ??= app(VentaSinStock::class)->permitidaConLotes($actor);
    }

    /**
     * Si $faltan trae algo que el aviso aceptado no mostró: otro producto o unidades vencidas que no se avisaron.
     *
     * @param  list<array{id: int, vencidas: string|null, ...}>  $faltan
     * @param  list<array{id: int, vencidas: string|null, ...}>  $avisados
     */
    protected function faltaAvisar(array $faltan, array $avisados): bool
    {
        $conVencidas = array_column(array_filter($avisados, fn (array $a): bool => $a['vencidas'] !== null), 'id');

        return array_diff(array_column($faltan, 'id'), array_column($avisados, 'id')) !== []
            || array_diff(array_column(array_filter($faltan, fn (array $f): bool => $f['vencidas'] !== null), 'id'), $conVencidas) !== [];
    }

    /**
     * Productos de la venta que quedarían en negativo, sumando las líneas repetidas. Vacío si nada falta o si algo de
     * lo que falta no se puede vender sin stock: ahí no hay nada que confirmar y la venta se rechaza como siempre.
     *
     * @return list<array{id: int, nombre: string, hay: string, vendes: string, quedara: string, conLote: bool, vencidas: string|null}>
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
                // «Hay» no cuenta lo vencido (stock vendible); se muestra aparte.
                'conLote' => $producto->controla_vencimiento && app(LibroLotes::class)->activo((int) $producto->empresa_id), 'vencidas' => $datos['vencidas'][$productoId] ?? null,
            ];
        }

        return $faltan;
    }
}
