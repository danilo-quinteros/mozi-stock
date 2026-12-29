<?php

namespace App\Domain\Inventario\Consultas;

use App\Models\Producto;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Productos que quedaron bajo cero por vender sin stock registrado, o materias primas por producir sin él, para los
 * avisos de Inicio. Una consulta por clase, acotada a la empresa: recorre sus filas de stock_niveles por el índice único (empresa, sucursal, producto), como el conteo de
 * stock bajo que ya hace el panel.
 */
final class StockNegativo
{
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
            ->where('sn.cantidad', '<', 0)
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
