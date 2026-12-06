<?php

namespace App\Domain\ListasCompartidas;

use App\Domain\Ventas\CalculadoraPedido;
use App\Enums\EstadoPedido;
use App\Enums\TipoPrecio;
use App\Models\ListaCompartida;
use App\Models\Pedido;
use App\Models\Producto;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Arma y valida las líneas de una lista (§ 5): [{clave, nombre, cantidad, precio|null}], una por producto, con
 * importes como texto decimal. Todo se lee con la empresa de quien actúa; del navegador solo se toman ids de
 * producto, cantidades y (en la revisión de Cyclone) precios, validados aquí. Solo lee: no escribe nada.
 */
final class Lineas
{
    /**
     * Distribuidora → Cyclone, desde Nueva compra sin guardar. Solo van los productos enlazados con Cyclone. El costo
     * escrito viaja como propuesta de precio: Cyclone lo confirma o lo cambia al revisar.
     *
     * @param  list<array<string, mixed>>  $entrada  líneas de la pantalla de compra
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>}
     */
    public static function desdeCompra(int $empresaId, array $entrada): array
    {
        // Una línea por producto: en compras el mismo producto puede ir en varias líneas (una por lote).
        $cantidades = [];
        $costos = [];

        foreach ($entrada as $linea) {
            $id = (int) ($linea['id'] ?? 0);
            $cantidad = Decimal::normalizar(is_scalar($linea['cantidad'] ?? null) ? (string) $linea['cantidad'] : '', Decimal::ESCALA_CANTIDAD);

            if ($id <= 0 || $cantidad === null || Decimal::comparar($cantidad, '0') <= 0) {
                continue;
            }

            $cantidades[$id] = Decimal::sumar($cantidades[$id] ?? '0', $cantidad);
            $costo = Decimal::normalizar(is_scalar($linea['costo'] ?? null) ? (string) $linea['costo'] : '', Decimal::ESCALA_DINERO);

            if (! isset($costos[$id]) && $costo !== null && Decimal::comparar($costo, '0', Decimal::ESCALA_DINERO) > 0) {
                $costos[$id] = $costo;
            }
        }

        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $empresaId)
            ->whereIn('id', array_keys($cantidades))->get()->keyBy('id');
        $claves = SocioCyclone::clavesDistribuidora($empresaId, array_keys($cantidades));
        $salida = [];
        $fuera = [];

        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos->get($id);

            if ($producto === null) {
                continue;
            }

            if (! isset($claves[$id])) {
                $fuera[] = $producto->nombre;

                continue;
            }

            if (! self::cantidadValida($producto, $cantidad)) {
                $fuera[] = self::texto(':producto (cantidad no válida)', ['producto' => $producto->nombre]);

                continue;
            }

            $salida[] = ['clave' => $claves[$id], 'nombre' => $producto->nombre, 'cantidad' => Decimal::simple($cantidad), 'precio' => $costos[$id] ?? null];
        }

        return ['lineas' => $salida, 'fuera' => $fuera];
    }

    /**
     * Cyclone → distribuidora, desde el editor de pedidos sin guardar. Precio: el que el pedido pone a la línea (lista
     * de precios o precio ya cotizado, con su descuento de línea), entre la cantidad y a céntimos. El descuento global
     * no se reparte.
     *
     * @param  list<array<string, mixed>>  $entrada  líneas del editor
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>}
     */
    public static function desdePedido(int $cycloneId, array $entrada, ?int $pedidoId): array
    {
        $ids = array_values(array_unique(array_map(fn (array $l): int => (int) ($l['id'] ?? 0), $entrada)));
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $cycloneId)->where('activo', true)
            ->where('clase', Producto::CLASE_VENTA)->whereIn('id', $ids)->get()->keyBy('id');
        $pendiente = $pedidoId !== null && Pedido::withoutGlobalScopes()->where('empresa_id', $cycloneId)->whereKey($pedidoId)
            ->where('estado', EstadoPedido::Pendiente->value)->exists();
        $cotizados = ! $pendiente ? collect() : DB::table('pedido_items')->where('empresa_id', $cycloneId)->where('pedido_id', $pedidoId)
            ->get(['producto_id', 'tipo_precio', 'precio_unitario'])->keyBy(fn (object $i): string => $i->producto_id.':'.$i->tipo_precio);
        $claves = SocioCyclone::clavesCyclone($cycloneId, $ids);

        $calculo = [];
        $origen = [];
        $fuera = [];

        foreach ($entrada as $linea) {
            $producto = $productos->get((int) ($linea['id'] ?? 0));

            if ($producto === null) {
                continue;
            }

            $tipo = TipoPrecio::tryFrom((string) ($linea['tipo_precio'] ?? '')) ?? TipoPrecio::Consumidor;
            $precio = $cotizados->get($producto->id.':'.$tipo->value)->precio_unitario ?? $producto->{$tipo->columna()};
            $cantidad = Decimal::normalizar(is_scalar($linea['cantidad'] ?? null) ? (string) $linea['cantidad'] : '', Decimal::ESCALA_CANTIDAD);
            $descuento = Decimal::normalizar(trim((string) ($linea['descuento_valor'] ?? '')) === '' ? '0' : (string) $linea['descuento_valor'], Decimal::ESCALA_DINERO);

            $motivo = match (true) {
                ! isset($claves[$producto->id]) => self::texto('no está en el catálogo de las distribuidoras'),
                $precio === null => self::texto('sin precio :lista', ['lista' => mb_strtolower($tipo->etiqueta())]),
                $cantidad === null || ! self::cantidadValida($producto, $cantidad) => self::texto('cantidad no válida'),
                $descuento === null || Decimal::comparar($descuento, '0', Decimal::ESCALA_DINERO) < 0 => self::texto('descuento no válido'),
                default => null,
            };

            if ($motivo !== null) {
                $fuera[] = $producto->nombre.' ('.$motivo.')';

                continue;
            }

            $calculo[] = ['cantidad' => (string) $cantidad, 'precio_unitario' => (string) $precio,
                'descuento_tipo' => ($linea['descuento_tipo'] ?? 'bs') === 'pct' ? 'pct' : 'bs', 'descuento_valor' => (string) $descuento];
            $origen[] = $producto;
        }

        $resultado = $calculo === [] ? ['lineas' => []] : CalculadoraPedido::calcular($calculo, 'bs', '0.00');
        // El mismo producto puede ir en dos líneas (dos listas de precio): se suman en una.
        $porClave = [];

        foreach ($origen as $indice => $producto) {
            $clave = $claves[$producto->id];
            $porClave[$clave] ??= ['nombre' => $producto->nombre, 'cantidad' => '0', 'total' => '0.00'];
            $porClave[$clave]['cantidad'] = Decimal::sumar($porClave[$clave]['cantidad'], $calculo[$indice]['cantidad']);
            $porClave[$clave]['total'] = Decimal::sumar($porClave[$clave]['total'], $resultado['lineas'][$indice]['total'], Decimal::ESCALA_DINERO);
        }

        $salida = [];

        foreach ($porClave as $clave => $fila) {
            $precio = Decimal::redondear(Decimal::dividir($fila['total'], $fila['cantidad'], 6), Decimal::ESCALA_DINERO);
            $salida[] = ['clave' => (string) $clave, 'nombre' => $fila['nombre'], 'cantidad' => Decimal::simple($fila['cantidad']), 'precio' => $precio];
        }

        return ['lineas' => $salida, 'fuera' => $fuera];
    }

    /**
     * Revisión de Cyclone: solo cambia cantidades y precios de líneas que ya están en la lista, o las quita. No agrega
     * productos. Cada precio es obligatorio (≥ 0, hasta 2 decimales) y las cantidades siguen la regla del producto de
     * Cyclone.
     *
     * @param  array<int|string, mixed>  $entrada  [{clave, cantidad, precio}], tal como llega del navegador
     * @return list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>
     */
    public static function revisadas(ListaCompartida $lista, array $entrada): array
    {
        $actuales = [];

        foreach ($lista->lineas as $linea) {
            $actuales[(string) $linea['clave']] = $linea;
        }

        $porClave = SocioCyclone::productosCyclone($lista->empresa_cyclone_id, array_keys($actuales));
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $lista->empresa_cyclone_id)
            ->whereIn('id', array_values($porClave))->get()->keyBy('id');
        $salida = [];
        $vistas = [];

        foreach (array_values($entrada) as $indice => $fila) {
            $linea = is_array($fila) ? $fila : [];
            $clave = is_scalar($linea['clave'] ?? null) ? (string) $linea['clave'] : '';
            $actual = $actuales[$clave] ?? null;

            if ($actual === null || isset($vistas[$clave])) {
                throw ValidationException::withMessages(['lineas' => self::texto('La lista cambió. Vuelve a abrirla.')]);
            }

            $vistas[$clave] = true;
            $producto = isset($porClave[$clave]) ? $productos->get($porClave[$clave]) : null;
            $cantidad = Decimal::normalizar(is_scalar($linea['cantidad'] ?? null) ? (string) $linea['cantidad'] : '', Decimal::ESCALA_CANTIDAD);
            $precio = Decimal::normalizar(is_scalar($linea['precio'] ?? null) ? trim((string) $linea['precio']) : '', Decimal::ESCALA_DINERO);

            if ($producto === null) {
                throw ValidationException::withMessages(["lineas.{$indice}.cantidad" => self::texto(':producto ya no está a la venta. Quítalo de la lista.', ['producto' => $actual['nombre']])]);
            }

            if ($cantidad === null || Decimal::comparar($cantidad, '0') <= 0 || ! self::cantidadValida($producto, $cantidad)) {
                throw ValidationException::withMessages(["lineas.{$indice}.cantidad" => self::texto(':producto: revisa la cantidad.', ['producto' => $producto->nombre])]);
            }

            if ($precio === null || Decimal::comparar($precio, '0', Decimal::ESCALA_DINERO) < 0) {
                throw ValidationException::withMessages(["lineas.{$indice}.precio" => self::texto(':producto: escribe el precio (mayor o igual a 0, con hasta 2 decimales).', ['producto' => $producto->nombre])]);
            }

            $salida[] = ['clave' => $clave, 'nombre' => $producto->nombre, 'cantidad' => Decimal::simple($cantidad), 'precio' => $precio];
        }

        self::exigirTamano($salida);

        return $salida;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    public static function exigirTamano(array $lineas): void
    {
        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => self::texto('La lista necesita al menos un producto.')]);
        }

        if (count($lineas) > ListaCompartida::MAX_LINEAS) {
            throw ValidationException::withMessages(['lineas' => self::texto('Una lista admite hasta :max productos.', ['max' => (string) ListaCompartida::MAX_LINEAS])]);
        }
    }

    /**
     * Total de la lista (solo líneas con precio).
     *
     * @param  list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>  $lineas
     */
    public static function total(array $lineas): string
    {
        $total = '0.00';

        foreach ($lineas as $linea) {
            if ($linea['precio'] !== null) {
                $total = Decimal::sumar($total, self::subtotal($linea['cantidad'], $linea['precio']), Decimal::ESCALA_DINERO);
            }
        }

        return $total;
    }

    public static function subtotal(string $cantidad, string $precio): string
    {
        return Decimal::redondear(Decimal::multiplicar($cantidad, $precio, 6), Decimal::ESCALA_DINERO);
    }

    /** Productos por unidad (o con unidad sin decimales): solo cantidades enteras. */
    public static function cantidadValida(Producto $producto, string $cantidad): bool
    {
        $entera = ($producto->tipo_venta ?? 'unidad') !== 'medida' || ! (bool) ($producto->unidad->admite_decimales ?? false);

        return Decimal::comparar($cantidad, '0') > 0 && (! $entera || Decimal::esEntero($cantidad));
    }

    /**
     * Texto traducido: las claves de este módulo son frases (lang/en.json), nunca grupos de un archivo PHP.
     *
     * @param  array<string, string>  $reemplazos
     */
    public static function texto(string $clave, array $reemplazos = []): string
    {
        $texto = __($clave, $reemplazos);

        return is_string($texto) ? $texto : $clave;
    }
}
