<?php

namespace App\Domain\Reportes\Consultas;

use App\Domain\Caja\Consultas\ReporteCaja;
use App\Domain\Reportes\Periodo;
use App\Support\CollationConexion;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Dinero real, siempre desde movimientos_caja (única fuente monetaria): cuotas iniciales y
 * abonos en la fecha en que se recibieron; las salidas (compras, egresos y reembolsos) en la
 * fecha en que se pagaron. Nunca suma totales de ventas ni pedidos.
 */
final class Cobros
{
    /**
     * Entradas de dinero que no son cobros a clientes: lo que devuelve anular o corregir una compra o un egreso, y anular
     * un pago de cuenta por pagar (29/12/2026). Entran a caja y a su neto, pero no a «Cobrado hoy», «Cobros reales» ni a
     * la serie de cobros.
     */
    public const NO_COBROS = ['anulacion_compra', 'anulacion_egreso', 'anulacion_pago_cxp'];

    /** Tarjetas de la pestaña Cobros de Reportes. */
    public const MEDIOS = ['todos', 'efectivo', 'electronico', 'creditos'];

    /**
     * Totales del período: ingresos y egresos por medio, y neto. `cobrado` es la parte de los ingresos que son cobros
     * (sin NO_COBROS).
     *
     * @return array{cobrado: array{efectivo: string, electronico: string, total: string}, efectivo: string, electronico: string, total: string, egresos_efectivo: string, egresos_electronico: string, egresos: string, neto_efectivo: string, neto_electronico: string, neto: string}
     */
    public static function resumen(int $empresaId, Periodo $periodo, ?int $sucursalId = null, string $metodo = '', ?int $cajaId = null): array
    {
        $noCobros = implode(', ', array_fill(0, count(self::NO_COBROS), '?'));
        $fila = self::base($empresaId, $periodo, $sucursalId, $metodo, cajaId: $cajaId)
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'ingreso' AND metodo = 'efectivo' AND origen_tipo NOT IN ({$noCobros}) THEN monto END), 0) AS cobrado_efectivo", self::NO_COBROS)
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'ingreso' AND metodo = 'electronico' AND origen_tipo NOT IN ({$noCobros}) THEN monto END), 0) AS cobrado_electronico", self::NO_COBROS)
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'ingreso' AND metodo = 'efectivo' THEN monto END), 0) AS efectivo")
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'ingreso' AND metodo = 'electronico' THEN monto END), 0) AS electronico")
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'egreso' AND metodo = 'efectivo' THEN monto END), 0) AS egresos_efectivo")
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'egreso' AND metodo = 'electronico' THEN monto END), 0) AS egresos_electronico")
            ->first();

        $cobradoEfectivo = Decimal::redondear((string) ($fila->cobrado_efectivo ?? '0'));
        $cobradoElectronico = Decimal::redondear((string) ($fila->cobrado_electronico ?? '0'));
        $efectivo = Decimal::redondear((string) ($fila->efectivo ?? '0'));
        $electronico = Decimal::redondear((string) ($fila->electronico ?? '0'));
        $egresosEfectivo = Decimal::redondear((string) ($fila->egresos_efectivo ?? '0'));
        $egresosElectronico = Decimal::redondear((string) ($fila->egresos_electronico ?? '0'));
        $total = Decimal::sumar($efectivo, $electronico, Decimal::ESCALA_DINERO);
        $egresos = Decimal::sumar($egresosEfectivo, $egresosElectronico, Decimal::ESCALA_DINERO);

        return [
            'cobrado' => ['efectivo' => $cobradoEfectivo, 'electronico' => $cobradoElectronico, 'total' => Decimal::sumar($cobradoEfectivo, $cobradoElectronico, Decimal::ESCALA_DINERO)],
            'efectivo' => $efectivo,
            'electronico' => $electronico,
            'total' => $total,
            'egresos_efectivo' => $egresosEfectivo,
            'egresos_electronico' => $egresosElectronico,
            'egresos' => $egresos,
            'neto_efectivo' => Decimal::restar($efectivo, $egresosEfectivo, Decimal::ESCALA_DINERO),
            'neto_electronico' => Decimal::restar($electronico, $egresosElectronico, Decimal::ESCALA_DINERO),
            'neto' => Decimal::restar($total, $egresos, Decimal::ESCALA_DINERO),
        ];
    }

    /**
     * Parte de los cobros que son abonos de créditos y cuentas por cobrar, cada uno una sola vez y en su día; no incluye
     * cuotas iniciales ni ventas al contado. Es la suma de las filas de reporte('creditos').
     */
    public static function deCreditos(int $empresaId, Periodo $periodo, ?int $sucursalId = null): string
    {
        return Decimal::redondear((string) self::base($empresaId, $periodo, $sucursalId, alias: 'm')
            ->leftJoin('pagos_venta as p', fn (JoinClause $j) => $j->on('p.id', '=', 'm.origen_id')->where('m.origen_tipo', 'pago_venta'))
            ->where('m.sentido', 'ingreso')
            ->where(fn (Builder $q) => $q->where('m.origen_tipo', 'cobro')->orWhere('p.tipo', 'abono'))
            ->sum('m.monto'));
    }

    /**
     * Lista de la pestaña Cobros de Reportes y de su CSV. $medio: clave de MEDIOS; cualquier otra lista todos.
     */
    public static function reporte(int $empresaId, Periodo $periodo, ?int $sucursalId, string $medio, string $buscar = ''): Builder
    {
        return self::detalle($empresaId, $periodo, $sucursalId, in_array($medio, ['efectivo', 'electronico'], true) ? $medio : '', $buscar, soloCobros: true)
            ->when($medio === 'creditos', fn (Builder $q) => $q->where('tipo', 'abono'));
    }

    /**
     * Cobros por día de negocio: ['2026-10-20' => '50.00', ...] (solo días con cobros).
     *
     * @return array<string, string>
     */
    public static function porDia(int $empresaId, Periodo $periodo, ?int $sucursalId = null): array
    {
        return self::base($empresaId, $periodo, $sucursalId)
            ->where('sentido', 'ingreso')
            ->whereNotIn('origen_tipo', self::NO_COBROS)
            ->selectRaw("DATE(CONVERT_TZ(fecha_operacion, '+00:00', ?)) AS dia", [$periodo->desfase()])
            ->selectRaw('SUM(monto) AS total')
            ->groupBy('dia')
            ->pluck('total', 'dia')
            ->map(fn ($total) => Decimal::redondear((string) $total))
            ->all();
    }

    /**
     * Arqueo por sucursal: ingresos por medio, cobrado (ingresos sin NO_COBROS), salidas (compras, egresos y reembolsos) y neto
     * de cada sucursal activa en el período.
     *
     * @return list<\stdClass>
     */
    public static function porSucursal(int $empresaId, Periodo $periodo): array
    {
        [$inicio, $fin] = $periodo->limitesUtc();
        $noCobros = "'".implode("', '", self::NO_COBROS)."'";

        return array_values(DB::table('sucursales as s')
            ->leftJoin('movimientos_caja as m', function ($join) use ($inicio, $fin): void {
                $join->on('m.sucursal_id', '=', 's.id')
                    ->on('m.empresa_id', '=', 's.empresa_id')
                    ->where('m.fecha_operacion', '>=', $inicio)
                    ->where('m.fecha_operacion', '<', $fin);
            })
            ->where('s.empresa_id', $empresaId)
            ->groupBy('s.id', 's.nombre', 's.activa')
            ->orderBy('s.nombre')
            ->get([
                's.id', 's.nombre', 's.activa',
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'ingreso' AND m.metodo = 'efectivo' THEN m.monto END), 0) AS efectivo"),
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'ingreso' AND m.metodo = 'electronico' THEN m.monto END), 0) AS electronico"),
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'ingreso' THEN m.monto END), 0) AS total"),
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'ingreso' AND m.origen_tipo NOT IN ({$noCobros}) THEN m.monto END), 0) AS cobrado"),
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'egreso' THEN m.monto END), 0) AS salidas"),
                DB::raw("COALESCE(SUM(CASE WHEN m.sentido = 'ingreso' THEN m.monto ELSE -m.monto END), 0) AS neto"),
            ])
            ->filter(fn (object $fila) => $fila->activa || Decimal::comparar((string) $fila->total, '0', 2) !== 0
                || Decimal::comparar((string) $fila->salidas, '0', 2) !== 0)
            ->all());
    }

    /**
     * Una fila por cobro con sus importes tomados del libro de caja: la cuota inicial y los abonos
     * antiguos (origen pago_venta), los cobros posteriores (origen cobro, aplicados a una o varias
     * ventas o cuentas manuales; un cobro anulado sigue en su día, marcado) y el dinero que vuelve
     * al anular un pago de cuenta por pagar, una compra o un egreso (NO_COBROS), en la fecha de la anulación.
     * Cada entrada de dinero aparece una sola vez. Con $soloCobros quedan fuera las de NO_COBROS (reporte Cobros); la
     * caja las muestra. La pantalla y el CSV usan esta consulta;
     * referencia() y concepto() describen cada fila.
     */
    public static function detalle(int $empresaId, Periodo $periodo, ?int $sucursalId = null, string $metodo = '', string $buscar = '', ?int $cajaId = null, bool $soloCobros = false): Builder
    {
        $termino = trim($buscar);
        $patron = '%'.addcslashes($termino, '\\%_').'%';
        $numero = preg_replace('/\D/', '', $termino);
        $sumas = [
            DB::raw("SUM(CASE WHEN m.metodo = 'efectivo' THEN m.monto ELSE 0 END) AS efectivo"),
            DB::raw("SUM(CASE WHEN m.metodo = 'electronico' THEN m.monto ELSE 0 END) AS electronico"),
            DB::raw('SUM(m.monto) AS total'),
        ];
        // Todos los textos llevan la collation de la conexión: el UNION junta columnas de tablas distintas y, si en el servidor
        // no tienen la misma collation, MySQL lo rechaza con «Illegal mix of collations» (pasó en pruebas, 31/12/2026).
        $collate = CollationConexion::sufijo();
        $texto = fn (string $sql, string $alias): Expression => new Expression("{$sql}{$collate} AS {$alias}");

        $iniciales = self::base($empresaId, $periodo, $sucursalId, $metodo, 'm', $cajaId)
            ->where('m.sentido', 'ingreso')
            ->where('m.origen_tipo', 'pago_venta')
            ->join('pagos_venta as p', 'p.id', '=', 'm.origen_id')
            ->join('ventas as v', 'v.id', '=', 'p.venta_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->join('sucursales as s', 's.id', '=', 'm.sucursal_id')
            ->leftJoin('cajas as cj', 'cj.id', '=', 'm.caja_id')
            ->join('users as u', 'u.id', '=', 'p.recibido_por')
            ->join('users as vend', 'vend.id', '=', 'v.vendedor_id')
            ->when($termino !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('c.nombre', 'like', $patron)
                ->orWhere('u.name', 'like', $patron)
                ->orWhere('vend.name', 'like', $patron)
                ->when($numero !== '' && $numero !== null, fn (Builder $q) => $q->orWhere('v.numero', (int) $numero))))
            ->groupBy('p.id', 'p.fecha_cobro', 'p.tipo', 'p.metodo', 'p.nota', 'v.id', 'v.numero', 'c.nombre', 's.nombre', 'u.name', 'vend.name')
            ->select([
                $texto("'pago_venta'", 'origen'), 'p.id', 'p.fecha_cobro', $texto('p.tipo', 'tipo'), $texto('p.metodo', 'metodo'), $texto('p.nota', 'nota'), 'v.id as venta_id', 'v.numero as venta_numero',
                DB::raw('NULL AS cobro_numero'), DB::raw('1 AS ventas'), DB::raw('NULL AS cuenta_id'), DB::raw('NULL AS cuenta_numero'),
                $texto('c.nombre', 'cliente'), $texto('s.nombre', 'sucursal'), $texto('u.name', 'recibido_por'), $texto('vend.name', 'vendedor'),
                DB::raw('0 AS anulado'), DB::raw('NULL AS cxp_numero'), DB::raw('NULL AS documento_numero'), $texto('MAX(cj.nombre)', 'caja'), ...$sumas,
            ]);

        // Venta o cuenta cubierta por cada cobro: si cubre varias se informa la primera y cuántas son.
        $destinos = DB::table('cobro_aplicaciones')
            ->where('empresa_id', $empresaId)
            ->groupBy('cobro_id')
            ->select(['cobro_id', DB::raw('MIN(venta_id) AS venta_id'), DB::raw('MIN(cuenta_cobrar_id) AS cuenta_id'),
                DB::raw('COUNT(DISTINCT venta_id) + COUNT(DISTINCT cuenta_cobrar_id) AS documentos')]);

        $posteriores = self::base($empresaId, $periodo, $sucursalId, $metodo, 'm', $cajaId)
            ->where('m.sentido', 'ingreso')
            ->where('m.origen_tipo', 'cobro')
            ->join('cobros as co', 'co.id', '=', 'm.origen_id')
            ->joinSub($destinos, 'd', 'd.cobro_id', '=', 'co.id')
            ->leftJoin('ventas as v', 'v.id', '=', 'd.venta_id')
            ->leftJoin('cuentas_cobrar as cc', 'cc.id', '=', 'd.cuenta_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'co.cliente_id')
            ->join('sucursales as s', 's.id', '=', 'm.sucursal_id')
            ->leftJoin('cajas as cj', 'cj.id', '=', 'm.caja_id')
            ->join('users as u', 'u.id', '=', 'co.recibido_por')
            ->leftJoin('users as vend', 'vend.id', '=', 'v.vendedor_id')
            ->when($termino !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('c.nombre', 'like', $patron)
                ->orWhere('u.name', 'like', $patron)
                ->orWhere('vend.name', 'like', $patron)
                ->when($numero !== '' && $numero !== null, fn (Builder $q) => $q->orWhere('v.numero', (int) $numero)->orWhere('co.numero', (int) $numero))))
            ->groupBy('co.id', 'co.fecha_cobro', 'co.metodo', 'co.nota', 'co.numero', 'co.anulado_at', 'v.id', 'v.numero', 'd.documentos', 'd.cuenta_id', 'cc.numero',
                'c.nombre', 's.nombre', 'u.name', 'vend.name')
            ->select([
                $texto("'cobro'", 'origen'), 'co.id', 'co.fecha_cobro', $texto("'abono'", 'tipo'), $texto('co.metodo', 'metodo'), $texto('co.nota', 'nota'), 'v.id as venta_id', 'v.numero as venta_numero',
                'co.numero as cobro_numero', 'd.documentos as ventas', 'd.cuenta_id', 'cc.numero as cuenta_numero',
                $texto('c.nombre', 'cliente'), $texto('s.nombre', 'sucursal'), $texto('u.name', 'recibido_por'), $texto('vend.name', 'vendedor'),
                DB::raw('co.anulado_at IS NOT NULL AS anulado'), DB::raw('NULL AS cxp_numero'), DB::raw('NULL AS documento_numero'), $texto('MAX(cj.nombre)', 'caja'), ...$sumas,
            ]);

        $devueltos = self::base($empresaId, $periodo, $sucursalId, $metodo, 'm', $cajaId)
            ->where('m.sentido', 'ingreso')
            ->where('m.origen_tipo', 'anulacion_pago_cxp')
            ->join('pagos_cuenta_pagar as pc', 'pc.id', '=', 'm.origen_id')
            ->join('cuentas_pagar as cp', 'cp.id', '=', 'pc.cuenta_pagar_id')
            ->join('proveedores as pr', 'pr.id', '=', 'cp.proveedor_id')
            ->join('sucursales as s', 's.id', '=', 'm.sucursal_id')
            ->leftJoin('cajas as cj', 'cj.id', '=', 'm.caja_id')
            ->join('users as u', 'u.id', '=', 'm.usuario_id')
            ->when($termino !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('pr.nombre', 'like', $patron)
                ->orWhere('u.name', 'like', $patron)
                ->when($numero !== '' && $numero !== null, fn (Builder $q) => $q->orWhere('cp.numero', (int) $numero))))
            ->groupBy('pc.id', 'm.fecha_operacion', 'pc.metodo', 'pc.motivo_anulacion', 'cp.numero', 'pr.nombre', 's.nombre', 'u.name')
            ->select([
                $texto("'anulacion_pago_cxp'", 'origen'), 'pc.id', 'm.fecha_operacion as fecha_cobro', $texto("'anulacion'", 'tipo'), $texto('pc.metodo', 'metodo'),
                $texto('pc.motivo_anulacion', 'nota'), DB::raw('NULL AS venta_id'), DB::raw('NULL AS venta_numero'), DB::raw('NULL AS cobro_numero'), DB::raw('0 AS ventas'),
                DB::raw('NULL AS cuenta_id'), DB::raw('NULL AS cuenta_numero'), $texto('pr.nombre', 'cliente'), $texto('s.nombre', 'sucursal'), $texto('u.name', 'recibido_por'),
                DB::raw('NULL AS vendedor'), DB::raw('0 AS anulado'), 'cp.numero as cxp_numero', DB::raw('NULL AS documento_numero'), $texto('MAX(cj.nombre)', 'caja'), ...$sumas,
            ]);

        // Compra o egreso anulado: $tabla es siempre una de esas dos. Un egreso sin proveedor se reconoce por su descripción.
        $anulados = fn (string $origen, string $tabla): Builder => self::base($empresaId, $periodo, $sucursalId, $metodo, 'm', $cajaId)
            ->where('m.sentido', 'ingreso')
            ->where('m.origen_tipo', $origen)
            ->join("{$tabla} as doc", 'doc.id', '=', 'm.origen_id')
            ->leftJoin('proveedores as pr', 'pr.id', '=', 'doc.proveedor_id')
            ->join('sucursales as s', 's.id', '=', 'm.sucursal_id')
            ->leftJoin('cajas as cj', 'cj.id', '=', 'm.caja_id')
            ->join('users as u', 'u.id', '=', 'm.usuario_id')
            ->when($termino !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('pr.nombre', 'like', $patron)
                ->orWhere('u.name', 'like', $patron)
                ->when($numero !== '' && $numero !== null, fn (Builder $q) => $q->orWhere('doc.numero', (int) $numero))))
            ->groupBy('m.origen_tipo', 'doc.id', 'm.fecha_operacion', 'doc.metodo', 'doc.motivo_anulacion', 'doc.numero', 's.nombre', 'u.name')
            ->select([
                $texto('m.origen_tipo', 'origen'), 'doc.id', 'm.fecha_operacion as fecha_cobro', $texto("'anulacion'", 'tipo'), $texto('doc.metodo', 'metodo'),
                $texto('doc.motivo_anulacion', 'nota'), DB::raw('NULL AS venta_id'), DB::raw('NULL AS venta_numero'), DB::raw('NULL AS cobro_numero'), DB::raw('0 AS ventas'),
                DB::raw('NULL AS cuenta_id'), DB::raw('NULL AS cuenta_numero'), $texto($tabla === 'egresos' ? 'COALESCE(MAX(pr.nombre), MAX(doc.descripcion))' : 'MAX(pr.nombre)', 'cliente'), $texto('s.nombre', 'sucursal'), $texto('u.name', 'recibido_por'),
                DB::raw('NULL AS vendedor'), DB::raw('0 AS anulado'), DB::raw('NULL AS cxp_numero'), 'doc.numero as documento_numero', $texto('MAX(cj.nombre)', 'caja'), ...$sumas,
            ]);

        return DB::query()->fromSub($iniciales->unionAll($posteriores)
            ->when(! $soloCobros, fn (Builder $q) => $q->unionAll($devueltos)
                ->unionAll($anulados('anulacion_compra', 'compras'))
                ->unionAll($anulados('anulacion_egreso', 'egresos'))), 'cobros_detalle')
            ->orderByDesc('fecha_cobro')
            ->orderByDesc('id');
    }

    /**
     * Documento cobrado en una fila de detalle(): la venta (V-00012), la cuenta manual
     * (CXC-00003) o, si el cobro cubrió varios documentos, el cobro (COB-00007 · 3 documentos).
     */
    public static function referencia(\stdClass $fila): string
    {
        $codigo = fn (string $serie, int|string|null $numero) => $serie.'-'.str_pad((string) $numero, 5, '0', STR_PAD_LEFT);

        return match (true) {
            $fila->origen === 'anulacion_pago_cxp' => $codigo('CXP', $fila->cxp_numero),
            $fila->origen === 'anulacion_compra' => $codigo('COM', $fila->documento_numero),
            $fila->origen === 'anulacion_egreso' => $codigo('EGR', $fila->documento_numero),
            (int) $fila->ventas > 1 => $codigo('COB', $fila->cobro_numero).' · '.__(':n documentos', ['n' => (int) $fila->ventas]),
            $fila->venta_numero !== null => $codigo('V', $fila->venta_numero),
            $fila->cuenta_numero !== null => $codigo('CXC', $fila->cuenta_numero),
            default => $codigo('COB', $fila->cobro_numero),
        };
    }

    public static function concepto(\stdClass $fila): string
    {
        return match (true) {
            $fila->origen === 'anulacion_pago_cxp' => __('Devolución de pago anulado'),
            $fila->origen === 'anulacion_compra' => __('Devolución de compra anulada'),
            $fila->origen === 'anulacion_egreso' => __('Devolución de egreso anulado'),
            $fila->tipo === 'inicial' => __('Cuota inicial'),
            (bool) $fila->anulado => __('Abono (anulado)'),
            default => __('Abono'),
        };
    }

    private static function base(int $empresaId, Periodo $periodo, ?int $sucursalId, string $metodo = '', ?string $alias = null, ?int $cajaId = null): Builder
    {
        [$inicio, $fin] = $periodo->limitesUtc();
        $col = fn (string $c) => $alias === null ? $c : "{$alias}.{$c}";

        return DB::table($alias === null ? 'movimientos_caja' : "movimientos_caja as {$alias}")
            ->where($col('empresa_id'), $empresaId)
            ->where($col('fecha_operacion'), '>=', $inicio)
            ->where($col('fecha_operacion'), '<', $fin)
            ->when($sucursalId !== null, fn (Builder $q) => $q->where($col('sucursal_id'), $sucursalId))
            ->when($cajaId !== null, fn (Builder $q) => ReporteCaja::filtrarCaja($q, $col('caja_id'), $cajaId))
            ->when(in_array($metodo, ['efectivo', 'electronico'], true), fn (Builder $q) => $q->where($col('metodo'), $metodo));
    }
}
