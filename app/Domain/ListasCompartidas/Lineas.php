<?php

namespace App\Domain\ListasCompartidas;

use App\Models\ListaCompartida;
use App\Models\Producto;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

/**
 * Arma y valida las líneas de una lista (§ 5): [{clave, nombre, cantidad, precio|null}], una por producto, con
 * importes como texto decimal. Todo se lee con la empresa de quien actúa; del navegador solo se toman ids de
 * producto, cantidades y (las de Cyclone) precios, validados aquí. Solo lee: no escribe nada.
 */
final class Lineas
{
    /**
     * Distribuidora → Cyclone, desde «Nueva compra» de Compras a Cyclone. Solo van los productos enlazados con Cyclone;
     * sin precio: lo pone Cyclone al revisar. Una línea por producto.
     *
     * @param  array<int|string, mixed>  $entrada  [{id, cantidad}] tal como llega del navegador
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>}
     */
    public static function deDistribuidora(int $empresaId, array $entrada): array
    {
        $cantidades = self::cantidadesPorProducto($entrada);
        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $empresaId)->where('activo', true)
            ->whereIn('id', array_keys($cantidades))->get()->keyBy('id');
        $claves = SocioCyclone::clavesDistribuidora($empresaId, array_keys($cantidades));
        $salida = [];
        $fuera = [];

        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos->get($id);

            if ($producto === null) {
                continue;
            }

            $motivo = match (true) {
                ! isset($claves[$id]) => self::texto('no es de Cyclone'),
                $cantidad === null || ! self::cantidadValida($producto, $cantidad) => self::texto('cantidad no válida'),
                default => null,
            };

            if ($motivo !== null) {
                $fuera[] = $producto->nombre.' ('.$motivo.')';

                continue;
            }

            $salida[] = ['clave' => $claves[$id], 'nombre' => $producto->nombre, 'cantidad' => Decimal::simple((string) $cantidad), 'precio' => null];
        }

        return ['lineas' => $salida, 'fuera' => $fuera];
    }

    /**
     * Cyclone → distribuidora, desde «Nueva venta» de Ventas a distribuidoras: cantidad y precio unitario de cada
     * producto (≥ 0, hasta 2 decimales). Solo productos de venta activos de Cyclone. Una línea por producto.
     *
     * @param  array<int|string, mixed>  $entrada  [{id, cantidad, precio}] tal como llega del navegador
     * @return array{lineas: list<array{clave: string, nombre: string, cantidad: string, precio: string|null}>, fuera: list<string>}
     */
    public static function deCyclone(int $cycloneId, array $entrada): array
    {
        $cantidades = self::cantidadesPorProducto($entrada);
        $precios = [];

        foreach ($entrada as $fila) {
            $linea = is_array($fila) ? $fila : [];
            $id = is_numeric($linea['id'] ?? null) ? (int) $linea['id'] : 0;
            $precios[$id] ??= Decimal::normalizar(is_scalar($linea['precio'] ?? null) ? trim((string) $linea['precio']) : '', Decimal::ESCALA_DINERO);
        }

        $productos = Producto::withoutGlobalScopes()->with('unidad')->where('empresa_id', $cycloneId)->where('activo', true)
            ->where('clase', Producto::CLASE_VENTA)->whereIn('id', array_keys($cantidades))->get()->keyBy('id');
        $claves = SocioCyclone::clavesCyclone($cycloneId, array_keys($cantidades));
        $salida = [];
        $fuera = [];

        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos->get($id);

            if ($producto === null) {
                continue;
            }

            $precio = $precios[$id] ?? null;
            $motivo = match (true) {
                ! isset($claves[$id]) => self::texto('no está en el catálogo de las distribuidoras'),
                $cantidad === null || ! self::cantidadValida($producto, $cantidad) => self::texto('cantidad no válida'),
                $precio === null || Decimal::comparar($precio, '0', Decimal::ESCALA_DINERO) < 0 => self::texto('precio no válido'),
                default => null,
            };

            if ($motivo !== null) {
                $fuera[] = $producto->nombre.' ('.$motivo.')';

                continue;
            }

            $salida[] = ['clave' => $claves[$id], 'nombre' => $producto->nombre, 'cantidad' => Decimal::simple((string) $cantidad), 'precio' => $precio];
        }

        return ['lineas' => $salida, 'fuera' => $fuera];
    }

    /**
     * Cantidad por producto (ids positivos). Una cantidad ilegible o ≤ 0 queda como null para avisarla.
     *
     * @param  array<int|string, mixed>  $entrada
     * @return array<int, string|null>
     */
    private static function cantidadesPorProducto(array $entrada): array
    {
        $cantidades = [];

        foreach ($entrada as $fila) {
            $linea = is_array($fila) ? $fila : [];
            $id = is_numeric($linea['id'] ?? null) ? (int) $linea['id'] : 0;

            if ($id <= 0) {
                continue;
            }

            $cantidad = Decimal::normalizar(is_scalar($linea['cantidad'] ?? null) ? trim((string) $linea['cantidad']) : '', Decimal::ESCALA_CANTIDAD);
            if (array_key_exists($id, $cantidades) && $cantidades[$id] === null) {
                continue;
            }

            $cantidades[$id] = $cantidad !== null && Decimal::comparar($cantidad, '0') > 0
                ? Decimal::sumar($cantidades[$id] ?? '0', $cantidad) : null;
        }

        return $cantidades;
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
