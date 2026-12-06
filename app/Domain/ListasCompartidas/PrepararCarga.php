<?php

namespace App\Domain\ListasCompartidas;

use App\Models\CatalogoExternoProducto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\ListaCompartida;
use App\Models\ListaCompartidaCarga;
use App\Models\ListaCompartidaCliente;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Traduce una lista ya validada (ResolverLista) a los productos de la empresa que la carga, para la vista previa y
 * para la carga. Todo se lee en el momento, con la empresa de quien carga; nada viene del navegador.
 * Solo lee: no escribe nada.
 */
final class PrepararCarga
{
    /**
     * L1, Cyclone carga en Nuevo pedido. Precio: el que el pedido pone siempre (su lista de precios).
     *
     * @return array{origen: string, fecha: CarbonInterface, ultima_carga: CarbonInterface|null, distribuidora_id: int,
     *     cliente: array{id: int, nombre: string, recordado: bool}|null,
     *     lineas: list<array{producto_id: int|null, nombre: string, cantidad: string, stock: string|null, motivo: string|null}>}
     */
    public function paraPedido(User $actor, ListaCompartida $lista, ?int $sucursalId): array
    {
        $cycloneId = (int) $actor->empresa_id;
        $lineas = $lista->lineas;
        $porClave = SocioCyclone::productosCyclone($cycloneId, array_map(fn (array $l): string => (string) $l['clave'], $lineas));
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $cycloneId)
            ->whereIn('id', array_values($porClave))->get()->keyBy('id')->all();
        $stock = $sucursalId === null ? collect() : DB::table('stock_niveles')->where('empresa_id', $cycloneId)
            ->where('sucursal_id', $sucursalId)->whereIn('producto_id', array_values($porClave))->pluck('cantidad', 'producto_id');

        $filas = [];
        foreach ($lineas as $linea) {
            $id = $porClave[(string) $linea['clave']] ?? null;
            $producto = $id === null ? null : ($productos[$id] ?? null);
            $motivo = $producto === null ? self::texto('Ya no está a la venta en Cyclone') : $this->motivoCantidad($producto->tipo_venta, (string) $linea['cantidad']);

            $filas[] = [
                'producto_id' => $motivo === null ? $producto->id : null,
                'nombre' => $producto->nombre ?? (string) $linea['nombre'],
                'cantidad' => (string) $linea['cantidad'],
                'stock' => $producto === null || ! $producto->controla_stock ? null : Decimal::simple((string) ($stock[$producto->id] ?? '0')),
                'motivo' => $motivo,
            ];
        }

        return [
            'origen' => (string) Empresa::query()->whereKey($lista->empresa_origen_id)->value('nombre'),
            'fecha' => $lista->created_at ?? now(),
            'ultima_carga' => $this->ultimaCarga($lista, $cycloneId),
            'distribuidora_id' => $lista->empresa_origen_id,
            'cliente' => $this->clienteDe($cycloneId, $lista->empresa_origen_id),
            'lineas' => $filas,
        ];
    }

    /**
     * L2, la distribuidora carga en Nueva compra: proveedor Cyclone y el precio compartido como costo.
     * Un producto que la distribuidora aún no tiene se agrega a su catálogo solo si quien carga puede crear
     * productos (administrador); si no, queda fuera con aviso.
     *
     * @return array{origen: string, fecha: CarbonInterface, ultima_carga: CarbonInterface|null, proveedor_id: int|null,
     *     lineas: list<array{producto_id: int|null, catalogo_id: int|null, nombre: string, cantidad: string, costo: string|null, motivo: string|null}>}
     */
    public function paraCompra(User $actor, ListaCompartida $lista): array
    {
        $empresaId = (int) $actor->empresa_id;
        $lineas = $lista->lineas;
        $claves = array_map(fn (array $l): string => (string) $l['clave'], $lineas);
        $porClave = SocioCyclone::productosDistribuidora($empresaId, $claves);
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $empresaId)
            ->whereIn('id', array_values($porClave))->get()->keyBy('id')->all();
        $faltan = array_values(array_filter($claves, fn (string $c): bool => ! isset($porClave[$c])));
        $catalogo = $faltan === [] ? collect() : CatalogoExternoProducto::query()
            ->where('proveedor_externo_id', SocioCyclone::proveedor()?->id)->where('disponible', true)
            ->whereIn('externo_id', $faltan)->get(['id', 'externo_id', 'tipo_venta'])->keyBy(fn ($c): string => (string) $c->externo_id);
        $puedeAgregar = $actor->can('create', Producto::class);

        $filas = [];
        foreach ($lineas as $linea) {
            $clave = (string) $linea['clave'];
            $id = $porClave[$clave] ?? null;
            $producto = $id === null ? null : ($productos[$id] ?? null);
            $externo = $producto === null ? $catalogo->get($clave) : null;
            $nombre = $producto->nombre ?? (string) $linea['nombre'];
            $motivo = match (true) {
                $producto !== null => $this->motivoCantidad($producto->tipo_venta, (string) $linea['cantidad']),
                $externo === null => self::texto('Todavía no está en el catálogo de Cyclone'),
                ! $puedeAgregar => self::texto('Pide al administrador que lo agregue a tu catálogo'),
                default => $this->motivoCantidad((string) $externo->tipo_venta, (string) $linea['cantidad']),
            };
            $precio = $linea['precio'] ?? null;

            $filas[] = [
                'producto_id' => $motivo === null ? $producto?->id : null,
                'catalogo_id' => $motivo === null && $producto === null && $externo !== null ? (int) $externo->id : null,
                'nombre' => $nombre,
                'cantidad' => (string) $linea['cantidad'],
                'costo' => $precio === null ? null : Decimal::normalizar((string) $precio, Decimal::ESCALA_DINERO),
                'motivo' => $motivo,
            ];
        }

        $documento = trim((string) config('services.'.SocioCyclone::CODIGO_PROVEEDOR.'.proveedor.documento'));

        return [
            'origen' => (string) Empresa::query()->whereKey($lista->empresa_origen_id)->value('nombre'),
            'fecha' => $lista->created_at ?? now(),
            'ultima_carga' => $this->ultimaCarga($lista, $empresaId),
            'proveedor_id' => $documento === '' ? null : Proveedor::withoutGlobalScopes()->where('empresa_id', $empresaId)
                ->where('documento', $documento)->where('activo', true)->orderBy('id')->value('id'),
            'lineas' => $filas,
        ];
    }

    /** Productos por unidad: solo cantidades enteras (§ 7.8). */
    private function motivoCantidad(string $tipoVenta, string $cantidad): ?string
    {
        $valor = Decimal::normalizar($cantidad, Decimal::ESCALA_CANTIDAD);

        if ($valor === null || Decimal::comparar($valor, '0') <= 0 || ($tipoVenta !== 'medida' && ! Decimal::esEntero($valor))) {
            return self::texto('Cantidad no válida (:cantidad)', ['cantidad' => $cantidad]);
        }

        return null;
    }

    /**
     * Texto traducido: las claves de este módulo son frases (lang/en.json), nunca grupos de un archivo PHP.
     *
     * @param  array<string, string>  $reemplazos
     */
    private static function texto(string $clave, array $reemplazos = []): string
    {
        $texto = __($clave, $reemplazos);

        return is_string($texto) ? $texto : $clave;
    }

    private function ultimaCarga(ListaCompartida $lista, int $empresaId): ?CarbonInterface
    {
        $fecha = ListaCompartidaCarga::query()->where('lista_id', $lista->id)->where('empresa_id', $empresaId)->max('created_at');

        return $fecha === null ? null : Carbon::parse($fecha);
    }

    /**
     * Cliente de Cyclone para la distribuidora: el recordado o, si no hay, uno activo con el mismo NIT.
     *
     * @return array{id: int, nombre: string, recordado: bool}|null
     */
    private function clienteDe(int $cycloneId, int $distribuidoraId): ?array
    {
        $recordado = ListaCompartidaCliente::query()->where('empresa_id', $cycloneId)
            ->where('empresa_distribuidora_id', $distribuidoraId)->value('cliente_id');
        $cliente = $recordado === null ? null : Cliente::withoutGlobalScopes()->where('empresa_id', $cycloneId)
            ->whereKey($recordado)->where('activo', true)->first(['id', 'nombre']);

        if ($cliente !== null) {
            return ['id' => $cliente->id, 'nombre' => $cliente->nombre, 'recordado' => true];
        }

        $nit = trim((string) Empresa::query()->whereKey($distribuidoraId)->value('nit'));
        $cliente = $nit === '' ? null : Cliente::withoutGlobalScopes()->where('empresa_id', $cycloneId)
            ->where('documento', $nit)->where('activo', true)->orderBy('id')->first(['id', 'nombre']);

        return $cliente === null ? null : ['id' => $cliente->id, 'nombre' => $cliente->nombre, 'recordado' => false];
    }
}
