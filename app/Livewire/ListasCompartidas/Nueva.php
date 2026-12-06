<?php

namespace App\Livewire\ListasCompartidas;

use App\Domain\ListasCompartidas\Actions\EnviarLista;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Livewire\Concerns\CapturaProductos;
use App\Models\Producto;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Formulario resumido para enviar una lista (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.1 y § 3.2):
 *  - distribuidora, «Nueva compra» en Compras a Cyclone: solo productos enlazados con Cyclone y cantidades; los
 *    precios los pone Cyclone al revisar;
 *  - Cyclone, «Nueva venta» en Ventas a distribuidoras: la distribuidora, los productos, las cantidades y el precio
 *    de cada uno (sugerido: mayorista, o consumidor).
 * No es una compra ni una venta: no mueve stock, caja ni cuentas. EnviarLista vuelve a validar todo en el servidor.
 */
class Nueva extends Component
{
    use CapturaProductos;

    #[Locked]
    public string $lado;

    /** Sucursal cuyo stock muestra el panel «Agregar productos» (la activa del usuario). Solo informativo. */
    #[Locked]
    public ?string $sucursal_id = null;

    /** Cyclone: a qué distribuidora va la lista. */
    public string $distribuidora = '';

    /** Ya se envió: un doble clic o un reintento no crea otra lista. */
    #[Locked]
    public bool $enviada = false;

    /**
     * Precio sugerido por producto, consultado en bloque antes de agregar varios (Cyclone).
     *
     * @var array<int, string>
     */
    protected array $preciosSugeridos = [];

    protected ?int $proveedorCycloneId = null;

    public function mount(): void
    {
        $this->lado = Listas::lado($this->actor()) ?? abort(403);

        // Quien abre la URL del otro lado pasa a la suya.
        if (request()->routeIs(Listas::ruta(Listas::otro($this->lado), 'crear'))) {
            $this->redirectRoute(Listas::ruta($this->lado, 'crear'), navigate: false);

            return;
        }

        $sucursal = $this->actor()->sucursalActivaId();
        $this->sucursal_id = $sucursal === null ? null : (string) $sucursal;

        if ($this->cyclone() && count($distribuidoras = Listas::distribuidoras()) === 1) {
            $this->distribuidora = (string) array_key_first($distribuidoras);
        }
    }

    public function enviar(EnviarLista $accion): void
    {
        if ($this->enviada) {
            return;
        }

        $this->resetValidation();

        if ($this->lineas === []) {
            $this->addError('lineas', __('Agrega al menos un producto.'));

            return;
        }

        if ($this->cyclone() && $this->distribuidora === '') {
            $this->addError('distribuidora', __('Elige la distribuidora.'));

            return;
        }

        // Los errores (líneas o distribuidora) quedan en su lugar de la pantalla.
        $lista = $this->cyclone()
            ? $accion->deCyclone($this->actor(), (int) $this->distribuidora, array_map(
                fn (array $l): array => ['id' => $l['id'], 'cantidad' => $l['cantidad'], 'precio' => $l['costo'] ?? ''], $this->lineas))
            : $accion->deDistribuidora($this->actor(), $this->lineas);

        $this->enviada = true;
        session()->flash('aviso', $this->cyclone()
            ? __('Lista :codigo enviada. No se registró ninguna venta.', ['codigo' => $lista->codigo])
            : __('Lista :codigo enviada a Cyclone. No se registró ninguna compra.', ['codigo' => $lista->codigo]));
        $this->redirectRoute(Listas::ruta($this->lado, 'ver'), $lista->codigo, navigate: false);
    }

    public function render(): View
    {
        $cyclone = $this->cyclone();
        $datos = $this->datosDeLineas($this->sucursal_id === null ? null : (int) $this->sucursal_id);
        $filas = [];
        $total = '0.00';

        foreach ($this->lineas as $indice => $linea) {
            $producto = $datos['productos']->get($linea['id']);

            if ($producto === null) {
                continue;
            }

            $subtotal = null;

            if ($cyclone) {
                $cantidad = Decimal::normalizar((string) $linea['cantidad'], Decimal::ESCALA_CANTIDAD);
                $precio = Decimal::normalizar(trim((string) ($linea['costo'] ?? '')), Decimal::ESCALA_DINERO);
                $subtotal = $cantidad === null || $precio === null ? null : Lineas::subtotal($cantidad, $precio);
                $total = $subtotal === null ? $total : Decimal::sumar($total, $subtotal, Decimal::ESCALA_DINERO);
            }

            $filas[] = compact('indice', 'producto', 'subtotal');
        }

        $titulo = $cyclone ? __('Nueva venta a distribuidora') : __('Nueva compra a Cyclone');

        return view('livewire.listas-compartidas.nueva', [
            'cyclone' => $cyclone,
            'filas' => $filas,
            'total' => $total,
            'distribuidoras' => $cyclone ? Listas::distribuidoras() : [],
            'titulo' => $titulo,
            'bandeja' => Listas::ruta($this->lado),
        ])->title($titulo);
    }

    /**
     * Solo productos de venta: la lista no lleva materias primas.
     *
     * @return list<string>
     */
    protected function clasesCaptura(): array
    {
        return [Producto::CLASE_VENTA];
    }

    /**
     * La distribuidora solo ve los productos enlazados con el catálogo de Cyclone. Cyclone ve todos sus productos de
     * venta activos (todos tienen clave común).
     *
     * @param  Builder<Producto>  $consulta
     * @return Builder<Producto>
     */
    protected function limitarCaptura(Builder $consulta): Builder
    {
        if ($this->cyclone()) {
            return $consulta;
        }

        $this->proveedorCycloneId ??= SocioCyclone::proveedor()->id ?? 0;
        $proveedorId = $this->proveedorCycloneId;

        return $consulta->whereExists(fn (Consulta $v) => $v->selectRaw('1')->from('producto_vinculos_externos as v')
            ->whereColumn('v.producto_id', 'productos.id')->whereColumn('v.empresa_id', 'productos.empresa_id')
            ->where('v.proveedor_externo_id', $proveedorId));
    }

    /**
     * Cyclone: cada línea nace con el precio sugerido, que se puede cambiar.
     *
     * @return array{id: int, cantidad: string, costo?: string}
     */
    protected function nuevaLinea(int $productoId): array
    {
        if (! $this->cyclone()) {
            return ['id' => $productoId, 'cantidad' => '1'];
        }

        if (! array_key_exists($productoId, $this->preciosSugeridos)) {
            $this->prepararLineasNuevas([$productoId]);
        }

        return ['id' => $productoId, 'cantidad' => '1', 'costo' => $this->preciosSugeridos[$productoId] ?? ''];
    }

    /** @param  list<int>  $productoIds */
    protected function prepararLineasNuevas(array $productoIds): void
    {
        if (! $this->cyclone() || $productoIds === []) {
            return;
        }

        foreach (Producto::query()->whereIn('id', $productoIds)->get(['id', 'precio_mayorista', 'precio_consumidor']) as $producto) {
            $this->preciosSugeridos[$producto->id] = (string) ($producto->precio_mayorista ?? $producto->precio_consumidor);
        }
    }

    private function cyclone(): bool
    {
        return $this->lado === Listas::LADO_CYCLONE;
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
