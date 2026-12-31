<?php

namespace App\Domain\Inventario\Consultas;

use App\Models\Producto;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Productos que quedaron bajo cero por vender sin stock registrado, o materias primas por producir sin él, para los
 * avisos de Inicio. Una consulta por clase, acotada a la empresa: recorre sus filas de stock_niveles por el índice único
 * (empresa, sucursal, producto), como el conteo de stock bajo que ya hace el panel.
 *
 * En un producto con lote basta con que «Sin lote» esté bajo cero, aunque el total siga positivo: con 5 vencidas en el
 * estante y 3 vendidas sin registrar el total es 2, pero faltan 3 por poner al día.
 */
final class StockNegativo
{
    /**
     * La condición, en SQL, para una consulta con stock_niveles como «sn». $p: alias de productos. Los lotes solo se
     * miran en productos que los llevan, por el índice (empresa, sucursal, producto) de stock_lotes; bajo cero solo puede
     * estar «Sin lote».
     *
     * @param  literal-string  $p
     * @return literal-string
     */
    public static function sql(string $p = 'p'): string
    {
        return "(sn.cantidad < 0 OR ({$p}.controla_vencimiento = 1 AND EXISTS (SELECT 1 FROM stock_lotes sl WHERE sl.empresa_id = sn.empresa_id "
            .'AND sl.sucursal_id = sn.sucursal_id AND sl.producto_id = sn.producto_id AND sl.cantidad < 0)))';
    }

    /** Saldo «Sin lote» de un producto en una sucursal si está bajo cero; '0' si no falta nada o no lleva lote. */
    public static function sinLote(int $empresaId, int $sucursalId, int $productoId): string
    {
        return (string) (DB::table('stock_lotes')->where('empresa_id', $empresaId)->where('sucursal_id', $sucursalId)
            ->where('producto_id', $productoId)->where('cantidad', '<', 0)->value('cantidad') ?? '0');
    }

    /**
     * @param  int|null  $sucursalId  null: todas las activas
     * @return list<array{sucursal_id: int, sucursal: string, productos: int}> solo las sucursales que tienen
     */
    public static function porSucursal(int $empresaId, ?int $sucursalId = null, string $clase = Producto::CLASE_VENTA): array
    {
        return array_values(DB::table('stock_niveles as sn')
            ->join('productos as p', fn (JoinClause $j) => $j->on('p.id', '=', 'sn.producto_id')->on('p.empresa_id', '=', 'sn.empresa_id'))
            ->join('sucursales as s', fn (JoinClause $j) => $j->on('s.id', '=', 'sn.sucursal_id')->on('s.empresa_id', '=', 'sn.empresa_id'))
            ->where('sn.empresa_id', $empresaId)
            ->when($sucursalId !== null, fn ($q) => $q->where('sn.sucursal_id', $sucursalId))
            ->whereRaw(self::sql('p'))
            ->where('p.clase', $clase)
            ->where('p.activo', true)
            ->where('s.activa', true)
            ->groupBy('s.id', 's.nombre')
            ->orderBy('s.nombre')
            ->get(['s.id', 's.nombre', DB::raw('COUNT(*) as productos')])
            ->map(fn (object $f): array => ['sucursal_id' => (int) $f->id, 'sucursal' => (string) $f->nombre, 'productos' => (int) $f->productos])
            ->all());
    }
}
