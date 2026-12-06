<?php

namespace App\Livewire\ListasCompartidas;

use App\Domain\ListasCompartidas\Actions\ConvertirEnCompra;
use App\Domain\ListasCompartidas\Actions\ConvertirEnVenta;
use App\Domain\ListasCompartidas\Actions\ResponderLista;
use App\Domain\ListasCompartidas\Lineas;
use App\Domain\ListasCompartidas\Listas;
use App\Domain\ListasCompartidas\SocioCyclone;
use App\Enums\EstadoPedido;
use App\Livewire\Concerns\MuestraAvisos;
use App\Models\Compra;
use App\Models\ListaCompartida;
use App\Models\Producto;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Una lista entre Cyclone y una distribuidora (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3 y § 4). La ven solo sus dos
 * empresas. Cyclone la revisa mientras está pendiente; la distribuidora la acepta o la rechaza; ya aceptada, cada uno
 * la convierte en lo suyo. Las acciones vuelven a validar todo en el servidor (ResponderLista, ConvertirEn…).
 */
class Ver extends Component
{
    use MuestraAvisos;

    #[Locked]
    public int $listaId;

    #[Locked]
    public string $lado;

    /** Versión que la pantalla muestra: aceptar, rechazar y revisar se hacen sobre ella (§ 3.4). */
    #[Locked]
    public int $version;

    /**
     * Edición de Cyclone: [{clave, nombre, cantidad, precio}].
     *
     * @var list<array{clave: string, nombre: string, cantidad: string, precio: string}>
     */
    public array $lineas = [];

    public bool $confirmando = false;

    public bool $confirmandoRechazo = false;

    public string $motivoRechazo = '';

    public bool $confirmandoEliminar = false;

    public function mount(string $codigo): void
    {
        ['lista' => $lista, 'lado' => $lado] = Listas::visible($this->actor(), $codigo);
        $this->listaId = $lista->id;
        $this->lado = $lado;

        // El enlace de WhatsApp lleva a la URL de la otra empresa: cada una pasa a la suya.
        if (request()->routeIs(Listas::ruta(Listas::otro($lado), 'ver'))) {
            $this->redirectRoute(Listas::ruta($lado, 'ver'), $lista->codigo, navigate: false);

            return;
        }

        $this->cargar($lista);

        if (is_string($mensaje = session('aviso'))) {
            $this->avisar($mensaje);
        }
    }

    public function verNueva(): void
    {
        $this->cargar($this->lista());
        $this->resetValidation();
        $this->reset('confirmando', 'confirmandoRechazo', 'confirmandoEliminar', 'motivoRechazo');
    }

    public function quitarLinea(int $indice): void
    {
        $lineas = $this->lineas;
        unset($lineas[$indice]);
        $this->lineas = array_values($lineas);
        $this->resetValidation();
    }

    public function enviar(ResponderLista $accion): void
    {
        $this->confirmando = false;
        $this->resetValidation();

        $this->intentar(function () use ($accion): void {
            $lista = $accion->revisar($this->actor(), $this->listaId, $this->version, $this->lineas);
            $this->cargar($lista);
            $this->avisar(__('Lista enviada a :distribuidora. Si la acepta, podrás convertirla en venta.', ['distribuidora' => $lista->empresaDistribuidora->nombre]));
        });
    }

    public function aceptar(ResponderLista $accion): void
    {
        $this->confirmando = false;

        $this->intentar(function () use ($accion): void {
            $accion->aceptar($this->actor(), $this->listaId, $this->version);
            $this->avisar(__('Lista aceptada. Cuando recibas los productos, conviértela en compra.'));
        });
    }

    public function rechazar(ResponderLista $accion): void
    {
        $this->resetValidation('motivo');

        try {
            $accion->rechazar($this->actor(), $this->listaId, $this->version, $this->motivoRechazo);
        } catch (ValidationException $e) {
            // Sin motivo, la ventana sigue abierta con el error en su campo.
            if (isset($e->errors()['motivo'])) {
                throw $e;
            }

            $this->confirmandoRechazo = false;
            $this->intentar(fn () => throw $e);

            return;
        }

        $this->reset('confirmandoRechazo', 'motivoRechazo');
        $this->avisar(__('Lista rechazada.'));
    }

    public function eliminar(ResponderLista $accion): void
    {
        $this->confirmandoEliminar = false;

        $this->intentar(function () use ($accion): void {
            $codigo = $this->lista()->codigo;
            $accion->eliminar($this->actor(), $this->listaId);
            session()->flash('aviso', __('Lista :codigo eliminada.', ['codigo' => $codigo]));
            $this->redirectRoute(Listas::ruta($this->lado), navigate: false);
        });
    }

    public function convertirEnVenta(ConvertirEnVenta $accion): void
    {
        $this->intentar(function () use ($accion): void {
            $resultado = $accion->ejecutar($this->actor(), $this->listaId);
            session()->flash('aviso', $resultado['fuera'] === []
                ? __('Cotización :codigo creada con la lista. Elige el pago y confirma la venta.', ['codigo' => $resultado['pedido']->codigo()])
                : __('Cotización :codigo creada; quedaron fuera: :fuera.', ['codigo' => $resultado['pedido']->codigo(), 'fuera' => implode(', ', $resultado['fuera'])]));
            $this->redirectRoute('pedidos.editar', $resultado['pedido'], navigate: false);
        });
    }

    public function convertirEnCompra(ConvertirEnCompra $accion): void
    {
        $this->intentar(function () use ($accion): void {
            $lista = $accion->preparar($this->actor(), $this->listaId);
            $this->redirectRoute('compras.crear', ['lista' => $lista->codigo], navigate: false);
        });
    }

    public function render(): View
    {
        $lista = $this->lista();
        $lista->loadMissing(['empresaCyclone:id,nombre', 'empresaDistribuidora:id,nombre', 'pedido:id,empresa_id,numero,estado']);
        $cyclone = $this->lado === Listas::LADO_CYCLONE;
        $activa = $lista->pendiente() && ! $lista->vencida();
        $rechazada = $lista->estado === ListaCompartida::RECHAZADA;
        $filas = array_map(fn (array $l): array => $l + ['subtotal' => $l['precio'] === null ? null : Lineas::subtotal($l['cantidad'], $l['precio'])], $lista->lineas);
        $pedido = $cyclone && $lista->pedido !== null && $lista->pedido->estado !== EstadoPedido::Cancelado ? $lista->pedido : null;
        $compra = ! $cyclone && $lista->compra_id !== null
            ? Compra::query()->where('empresa_id', $this->actor()->empresa_id)->whereKey($lista->compra_id)->first() : null;
        $otra = $cyclone ? $lista->empresaDistribuidora->nombre : $lista->empresaCyclone->nombre;

        return view('livewire.listas-compartidas.ver', [
            'lista' => $lista,
            'cyclone' => $cyclone,
            'cambio' => $lista->version !== $this->version,
            'estado' => Listas::estado($lista, $this->lado),
            'otra' => $otra,
            'filas' => $filas,
            'total' => Lineas::total($lista->lineas),
            'edicionTotal' => $this->totalEdicion(),
            // Cyclone corrige una lista pendiente o rechazada y la (re)envía.
            'editable' => $cyclone && ($activa || $rechazada),
            'rechazada' => $rechazada,
            'responde' => ! $cyclone && $activa && $lista->estado === ListaCompartida::PENDIENTE_DISTRIBUIDORA,
            'convierte' => $lista->estado === ListaCompartida::ACEPTADA,
            'pedido' => $pedido,
            'compra' => $compra,
            'whatsapp' => __('Lista :codigo de :empresa: :enlace', ['codigo' => $lista->codigo, 'empresa' => (string) $this->actor()->empresa?->nombre,
                'enlace' => route(Listas::ruta(Listas::otro($this->lado), 'ver'), $lista->codigo)]),
            'bandeja' => Listas::ruta($this->lado),
        ])->title(__('Lista :codigo', ['codigo' => $lista->codigo]));
    }

    /** Total de lo que Cyclone está escribiendo (solo informativo; el servidor recalcula al enviar). */
    private function totalEdicion(): string
    {
        $total = '0.00';

        foreach ($this->lineas as $linea) {
            $cantidad = Decimal::normalizar((string) $linea['cantidad'], Decimal::ESCALA_CANTIDAD);
            $precio = Decimal::normalizar(trim((string) $linea['precio']), Decimal::ESCALA_DINERO);

            if ($cantidad !== null && $precio !== null) {
                $total = Decimal::sumar($total, Lineas::subtotal($cantidad, $precio), Decimal::ESCALA_DINERO);
            }
        }

        return $total;
    }

    /**
     * Ejecuta una acción mostrando sus errores: si la lista cambió, la pantalla ofrece «Ver la lista nueva»; los
     * errores de una línea quedan en su campo; el resto, como aviso.
     */
    private function intentar(callable $accion): void
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            $errores = $e->errors();

            if (isset($errores[ResponderLista::ERROR_VERSION])) {
                return;
            }

            if (collect(array_keys($errores))->contains(fn (string $clave): bool => str_starts_with($clave, 'lineas.'))) {
                throw $e;
            }

            $this->avisar((string) collect($errores)->flatten()->first(), 'warning');
        }
    }

    private function cargar(ListaCompartida $lista): void
    {
        $this->version = $lista->version;
        $this->lineas = [];

        if ($this->lado !== Listas::LADO_CYCLONE) {
            return;
        }

        // Precio sugerido para una línea sin precio (la distribuidora no escribió costo): mayorista, o consumidor.
        $sinPrecio = array_values(array_filter($lista->lineas, fn (array $l): bool => $l['precio'] === null));
        $porClave = $sinPrecio === [] ? [] : SocioCyclone::productosCyclone($lista->empresa_cyclone_id, array_map(fn (array $l): string => (string) $l['clave'], $sinPrecio));
        $productos = $porClave === [] ? collect() : Producto::withoutGlobalScopes()->where('empresa_id', $lista->empresa_cyclone_id)
            ->whereIn('id', array_values($porClave))->get(['id', 'precio_mayorista', 'precio_consumidor'])->keyBy('id');

        foreach ($lista->lineas as $linea) {
            $producto = isset($porClave[$linea['clave']]) ? $productos->get($porClave[$linea['clave']]) : null;
            $sugerido = $producto->precio_mayorista ?? $producto?->precio_consumidor;
            $this->lineas[] = [
                'clave' => (string) $linea['clave'],
                'nombre' => (string) $linea['nombre'],
                'cantidad' => Decimal::simple((string) $linea['cantidad']),
                'precio' => $linea['precio'] ?? ($sugerido === null ? '' : (string) $sugerido),
            ];
        }
    }

    private function lista(): ListaCompartida
    {
        return Listas::delLado($this->actor(), $this->lado)->whereKey($this->listaId)->firstOrFail();
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
