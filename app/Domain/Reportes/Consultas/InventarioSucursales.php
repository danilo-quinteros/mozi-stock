<?php

namespace App\Domain\Reportes\Consultas;

use App\Models\Producto;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Stock actual de cada producto activo en cada sucursal activa, con su mínimo efectivo.
 * Un producto sin movimientos en una sucursal figura con 0. Los productos sin control de
 * stock no figuran: no tienen stock que informar (ESPECIFICACION_PRODUCTOS_SIN_STOCK.md § 3).
 *
 * «Reponer pronto» deja lo que está en o bajo su mínimo, primero lo más urgente, y «Sin stock» lo que se agotó, tenga o no
 * mínimo. Ambas miran solo las sucursales que manejan el producto (SQL_LO_MANEJA): sin eso, cada sucursal vería «Sin stock»
 * en todo lo que nunca vendió.
 */
final class InventarioSucursales
{
    /** Tarjetas de la pestaña Inventario de Reportes. */
    public const VISTAS = ['todo', 'reponer', 'agotados'];

    /** Filtro «Tipo» del reporte => clase de producto (null: ambas). */
    public const TIPOS = ['productos' => Producto::CLASE_VENTA, 'materias' => Producto::CLASE_MATERIA_PRIMA, 'ambos' => null];

    /** Clase del filtro «Tipo». Sin Producción activa solo hay productos; un valor inventado también vuelve a ellos. */
    public static function clase(string $tipo, bool $conMaterias): ?string
    {
        return $conMaterias && array_key_exists($tipo, self::TIPOS) ? self::TIPOS[$tipo] : Producto::CLASE_VENTA;
    }

    /**
     * La sucursal maneja el producto: tiene existencias, un mínimo propio o algún movimiento allí. No basta con que haya
     * fila en stock_niveles: guardar los mínimos de un producto crea una en cero para cada sucursal.
     */
    private const SQL_LO_MANEJA = '(sn.cantidad <> 0 OR sn.stock_minimo IS NOT NULL OR EXISTS (SELECT 1 FROM movimientos_stock ms '
        .'WHERE ms.empresa_id = sn.empresa_id AND ms.sucursal_id = sn.sucursal_id AND ms.producto_id = sn.producto_id))';

    private const SQL_REPONER = '(COALESCE(sn.stock_minimo, p.stock_minimo) > 0 AND sn.cantidad <= COALESCE(sn.stock_minimo, p.stock_minimo) AND '.self::SQL_LO_MANEJA.')';

    private const SQL_AGOTADO = '(sn.cantidad <= 0 AND '.self::SQL_LO_MANEJA.')';

    /**
     * Cuántas filas tiene cada vista, en una consulta: el número de la tarjeta es el de su lista.
     *
     * @return array{todo: int, reponer: int, agotados: int}
     */
    public static function resumen(int $empresaId, ?int $sucursalId = null, ?string $clase = Producto::CLASE_VENTA): array
    {
        $fila = self::consulta($empresaId, $sucursalId, clase: $clase)->reorder()->select([
            DB::raw('COUNT(*) AS todo'),
            DB::raw('COALESCE(SUM(CASE WHEN '.self::SQL_REPONER.' THEN 1 ELSE 0 END), 0) AS reponer'),
            DB::raw('COALESCE(SUM(CASE WHEN '.self::SQL_AGOTADO.' THEN 1 ELSE 0 END), 0) AS agotados'),
        ])->first();

        return ['todo' => (int) ($fila->todo ?? 0), 'reponer' => (int) ($fila->reponer ?? 0), 'agotados' => (int) ($fila->agotados ?? 0)];
    }

    /**
     * @param  string  $vista  clave de VISTAS
     * @param  string|null  $clase  Producto::CLASE_VENTA, CLASE_MATERIA_PRIMA o null (ambas)
     */
    public static function consulta(int $empresaId, ?int $sucursalId = null, string $buscar = '', string $vista = 'todo', ?string $clase = Producto::CLASE_VENTA): Builder
    {
        $termino = trim($buscar);

        return DB::table('productos as p')
            ->join('sucursales as s', fn (JoinClause $j) => $j->on('s.empresa_id', '=', 'p.empresa_id')->where('s.activa', true))
            ->join('unidades_medida as u', 'u.id', '=', 'p.unidad_medida_id')
            // Con empresa_id el join usa el índice único (empresa, sucursal, producto) en vez de recorrer la tabla.
            ->leftJoin('stock_niveles as sn', fn (JoinClause $j) => $j->on('sn.empresa_id', '=', 'p.empresa_id')
                ->on('sn.sucursal_id', '=', 's.id')->on('sn.producto_id', '=', 'p.id'))
            ->where('p.empresa_id', $empresaId)
            ->where('p.activo', true)
            ->where('p.controla_stock', true)
            ->when($clase !== null, fn (Builder $q) => $q->where('p.clase', $clase))
            ->when($sucursalId !== null, fn (Builder $q) => $q->where('s.id', $sucursalId))
            ->when($termino !== '', fn (Builder $q) => Producto::filtrarPorTexto($q, $termino, 'p', 'u'))
            ->when($vista === 'agotados', fn (Builder $q) => $q->whereRaw(self::SQL_AGOTADO))
            ->when($vista === 'reponer', fn (Builder $q) => $q
                ->whereRaw(self::SQL_REPONER)
                ->orderByRaw('sn.cantidad / COALESCE(sn.stock_minimo, p.stock_minimo)'))
            ->orderBy('p.nombre')
            ->orderBy('s.nombre')
            ->select(['p.id', 'p.clase',
                DB::raw("CASE WHEN p.contenido IS NOT NULL THEN CONCAT(p.nombre, ' ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM p.contenido)), ' ', u.abreviatura) ELSE p.nombre END AS nombre"),
                'p.sku', DB::raw(Producto::sqlAbreviaturaStock('p', 'u').' AS abreviatura'), 's.id as sucursal_id', 's.nombre as sucursal',
                DB::raw('COALESCE(sn.cantidad, 0) AS stock'),
                DB::raw('COALESCE(sn.stock_minimo, p.stock_minimo) AS minimo')]);
    }
}
