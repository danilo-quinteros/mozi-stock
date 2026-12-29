<?php

namespace App\Domain\Inventario\Consultas;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Trazabilidad de un lote (ESPECIFICACION_LOTES_Y_VENCIMIENTOS.md § 4): cada movimiento del libro por lote con su
 * documento (compra y proveedor, venta y cliente, devolución, orden de producción, traspaso, ajuste o cambio de control) para responder
 * «¿a quién le vendí el lote X?». Una consulta con LEFT JOIN por tipo de documento, filtrada por empresa en cada tabla;
 * usa el índice movimientos_stock_lotes (empresa_id, lote_id, created_at).
 */
final class TrazabilidadLote
{
    public static function movimientos(int $empresaId, int $loteId): Builder
    {
        return DB::table('movimientos_stock_lotes as m')
            ->join('operaciones_inventario as o', 'o.id', '=', 'm.operacion_id')
            ->join('sucursales as s', 's.id', '=', 'm.sucursal_id')
            ->join('users as u', 'u.id', '=', 'o.usuario_id')
            ->leftJoin('sucursales as d', fn ($j) => $j->on('d.id', '=', 'o.sucursal_destino_id')->where('d.empresa_id', $empresaId))
            ->leftJoin('ventas as v', fn ($j) => $j->on('v.operacion_inventario_id', '=', 'o.id')->where('v.empresa_id', $empresaId))
            // La compra que ingresó el lote o, si la operación la anuló, la anulada.
            ->leftJoin('compras as c', fn ($j) => $j->where('c.empresa_id', $empresaId)->where(fn ($w) => $w
                ->whereColumn('c.operacion_inventario_id', 'o.id')->orWhereColumn('c.operacion_anulacion_id', 'o.id')))
            ->leftJoin('proveedores as pr', fn ($j) => $j->on('pr.id', '=', 'c.proveedor_id')->where('pr.empresa_id', $empresaId))
            ->leftJoin('devoluciones as dv', fn ($j) => $j->on('dv.operacion_inventario_id', '=', 'o.id')->where('dv.empresa_id', $empresaId))
            ->leftJoin('ventas as vd', fn ($j) => $j->on('vd.id', '=', 'dv.venta_id')->where('vd.empresa_id', $empresaId))
            ->leftJoin('clientes as cl', fn ($j) => $j->on('cl.id', '=', DB::raw('COALESCE(v.cliente_id, vd.cliente_id)'))->where('cl.empresa_id', $empresaId))
            // Producción: la orden de cada operación de consumo, cierre o anulación (índices únicos por operación).
            ->leftJoin('ordenes_produccion as op', fn ($j) => $j->where('op.empresa_id', $empresaId)->where(fn ($w) => $w
                ->whereColumn('op.operacion_consumo_id', 'o.id')->orWhereColumn('op.operacion_cierre_id', 'o.id')->orWhereColumn('op.operacion_anulacion_id', 'o.id')))
            // Envasado: el de la operación ENV (índice único empresa_id, operacion_id).
            ->leftJoin('envasados as en', fn ($j) => $j->on('en.operacion_id', '=', 'o.id')->where('en.empresa_id', $empresaId))
            ->where('m.empresa_id', $empresaId)
            ->where('o.empresa_id', $empresaId)
            ->where('s.empresa_id', $empresaId)
            ->where('m.lote_id', $loteId)
            ->orderByDesc('m.created_at')
            ->orderByDesc('m.id')
            ->select([
                'm.id', 'm.created_at', 'm.cantidad', 'm.saldo_posterior', 'm.sucursal_id', 's.nombre as sucursal',
                'o.serie', 'o.numero', 'o.tipo', 'o.motivo', 'o.nota', 'd.nombre as destino', 'u.name as usuario',
                'v.id as venta_id', 'c.id as compra_id', 'pr.nombre as proveedor', 'dv.venta_id as devolucion_venta_id', 'cl.nombre as cliente',
                'op.id as orden_id', 'op.numero as orden_numero', 'en.id as envasado_id', 'en.numero as envasado_numero',
            ]);
    }

    /**
     * Stock actual del lote por sucursal (solo las que tienen). «Sin lote» puede estar bajo cero.
     *
     * @return list<stdClass> filas con sucursal_id, sucursal y cantidad
     */
    public static function stock(int $empresaId, int $loteId): array
    {
        return array_values(DB::table('stock_lotes as sl')
            ->join('sucursales as s', 's.id', '=', 'sl.sucursal_id')
            ->where('sl.empresa_id', $empresaId)
            ->where('s.empresa_id', $empresaId)
            ->where('sl.lote_id', $loteId)
            ->where('sl.cantidad', '<>', 0)
            ->orderBy('s.nombre')
            ->get(['s.id as sucursal_id', 's.nombre as sucursal', 'sl.cantidad'])
            ->all());
    }
}
