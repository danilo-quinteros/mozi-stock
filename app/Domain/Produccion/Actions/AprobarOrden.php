<?php

namespace App\Domain\Produccion\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\Inventario\LibroStock;
use App\Domain\Produccion\CostoPromedio;
use App\Domain\Produccion\CostosPendientes;
use App\Domain\Produccion\LineasOrden;
use App\Domain\Produccion\ProduccionSinStock;
use App\Domain\Tenancy\ResolverSucursal;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\TipoOperacionInventario;
use App\Models\OrdenProduccion;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aprobar una orden Emitida (ESPECIFICACION_PRODUCCION.md § 6.2 y § 6.4): descuenta de la sucursal la materia prima
 * teórica en una operación de inventario `produccion` / `consumo` (FEFO entre lotes vigentes, M3). Si no alcanza, se
 * rechaza sin guardar nada (PR7), salvo que la empresa lo permita y quien aprueba autorice dejar esos materiales en
 * negativo (ProduccionSinStock). Guarda en cada línea el costo promedio de la materia prima en ese momento (§ 9); si una
 * no tiene costo, hay que escribirlo o confirmar que es gratis (CostosPendientes).
 *
 * Orden de bloqueo (§ 11): la orden (FOR UPDATE), las fichas de las materias primas (CostoPromedio::bloquear) y después
 * saldos y lotes en LibroStock. Repetir la solicitud con la orden ya aprobada no hace nada: el estado se lee con la
 * orden bloqueada.
 */
final class AprobarOrden
{
    public function __construct(
        private readonly LibroStock $stock,
        private readonly ResolverSucursal $sucursales,
        private readonly CostoPromedio $costos,
        private readonly CostosPendientes $pendientes,
        private readonly ProduccionSinStock $sinStock,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array{sin_stock?: mixed, costos?: mixed, gratis?: mixed}  $datos  sin_stock: materias primas autorizadas a quedar en
     *                                                                           negativo; costos: producto_id => costo escrito; gratis: ids confirmados sin costo
     */
    public function ejecutar(User $actor, OrdenProduccion $orden, array $datos = []): OrdenProduccion
    {
        Gate::forUser($actor)->authorize('update', $orden);

        $empresaId = (int) $actor->empresa_id;
        // Filas de saldo de las materias primas en la sucursal, antes y fuera de la transacción (como LibroStock).
        $this->stock->asegurarNiveles($empresaId, array_map(
            fn (array $l): array => ['sucursal_id' => $orden->sucursal_id, 'producto_id' => $l['producto_id']],
            LineasOrden::deOrden($empresaId, $orden->id),
        ));

        return DB::transaction(function () use ($actor, $empresaId, $orden, $datos): OrdenProduccion {
            $bloqueada = OrdenProduccion::query()->whereKey($orden->id)->lockForUpdate()->firstOrFail();
            // Otra vez con la orden bloqueada: mientras tanto pudo pasar a otra sucursal.
            Gate::forUser($actor)->authorize('update', $bloqueada);

            if (in_array($bloqueada->estado, [EstadoOrdenProduccion::Aprobada, EstadoOrdenProduccion::Finalizada], true)) {
                return $bloqueada;
            }

            if ($bloqueada->estado !== EstadoOrdenProduccion::Emitida) {
                throw ValidationException::withMessages(['orden' => __('La orden :codigo está anulada: no se puede aprobar.', ['codigo' => $bloqueada->codigo()])]);
            }

            $sucursal = $this->sucursales->paraOperacion($actor, $bloqueada->sucursal_id);
            $lineas = LineasOrden::deOrden($empresaId, $bloqueada->id);
            $inactivas = array_column(array_filter($lineas, fn (array $l): bool => ! $l['activo']), 'nombre');

            if ($inactivas !== []) {
                throw ValidationException::withMessages(['orden' => __('La orden usa materias primas inactivas (:materias). Actívalas en Materias primas o anula la orden.', [
                    'materias' => implode(', ', $inactivas),
                ])]);
            }

            // Fichas en exclusiva antes que los saldos (§ 11): el costo que se guarda es el último confirmado y, si
            // falta alguno, se completa aquí mismo sin que una compra lo cambie a la vez.
            $materiales = array_column($lineas, 'nombre', 'producto_id');
            $costos = $this->pendientes->completar($actor, $this->costos->bloquear($empresaId, array_keys($materiales)), $materiales, $datos['costos'] ?? null, $datos['gratis'] ?? null);
            $sinStock = $this->sinStock->autorizados($actor, $datos['sin_stock'] ?? null, array_keys($materiales));

            $operacion = $this->stock->aplicar($actor, [
                'tipo' => TipoOperacionInventario::Produccion,
                'motivo' => 'consumo',
                'sucursal_id' => $sucursal->id,
                'sucursal_destino_id' => null,
                'nota' => self::nota($bloqueada),
                'clave' => (string) Str::uuid(),
                'sin_stock' => $sinStock,
                'sin_stock_lotes' => true,
            ], array_map(fn (array $l): array => [
                'sucursal_id' => $sucursal->id, 'producto_id' => $l['producto_id'],
                'cantidad' => '-'.$l['cantidad_teorica'], 'nombre' => $l['nombre'],
            ], $lineas));

            $porLinea = [];

            foreach ($lineas as $linea) {
                $porLinea[$linea['id']] = $costos[$linea['producto_id']] ?? '0';
            }

            LineasOrden::actualizar($empresaId, 'costo_unitario', $porLinea);

            $bloqueada->estado = EstadoOrdenProduccion::Aprobada;
            $bloqueada->aprobada_en = Carbon::now();
            $bloqueada->aprobada_por = $actor->id;
            $bloqueada->operacion_consumo_id = $operacion->id;
            $bloqueada->save();

            $this->auditor->registrar('orden_produccion.aprobada', $bloqueada, $actor, $empresaId, ['estado' => EstadoOrdenProduccion::Emitida->value], [
                'estado' => EstadoOrdenProduccion::Aprobada->value, 'operacion' => $operacion->serie.'-'.$operacion->numero,
                'items' => array_map(fn (array $l): array => ['producto_id' => $l['producto_id'], 'cantidad' => $l['cantidad_teorica'], 'costo' => $porLinea[$l['id']]], $lineas),
            ] + (($negativos = $this->sinStock->negativos($operacion, $sinStock)) === [] ? [] : ['sin_stock' => $negativos]));

            return $bloqueada;
        }, attempts: 3);
    }

    /**
     * Nota de las operaciones de inventario de la orden (§ 6.4): «Orden OP-0015 · Suavizante».
     */
    public static function nota(OrdenProduccion $orden): string
    {
        $producto = DB::table('productos as p')->leftJoin('unidades_medida as um', 'um.id', '=', 'p.unidad_medida_id')
            ->where('p.empresa_id', $orden->empresa_id)->where('p.id', $orden->producto_id)
            ->selectRaw(Producto::sqlNombreCompleto().' as nombre')->value('nombre');

        return mb_substr(__('Orden :codigo · :producto', ['codigo' => $orden->codigo(), 'producto' => (string) $producto]), 0, 250);
    }
}
