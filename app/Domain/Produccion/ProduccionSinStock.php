<?php

namespace App\Domain\Produccion;

use App\Models\OperacionInventario;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Producción sin stock registrado (decisión del propietario, 29/12/2026): el material está en el almacén, pero el
 * sistema todavía no lo sabe. Hacen falta el interruptor de la empresa, el permiso «Producción» de quien aprueba y que
 * autorice los materiales que quedarán en negativo. Vale para las materias primas de una orden y los envases de un
 * envasado; el granel nunca, porque su lote pasa a las presentaciones.
 *
 * Las pantallas preguntan aquí qué mostrar; las acciones vuelven a preguntar dentro de la transacción.
 */
final class ProduccionSinStock
{
    /** Si la empresa lo permite y el usuario gestiona producción. Lee el interruptor de la base, no de la sesión. */
    public function permitida(User $actor): bool
    {
        return Gate::forUser($actor)->allows('usar-produccion')
            && (bool) DB::table('empresas')->where('id', $actor->empresa_id)->value('producir_sin_stock');
    }

    /**
     * Materiales que esta operación puede dejar en negativo: los que se autorizaron y además son suyos.
     *
     * @param  mixed  $autorizados  ids que vienen de la pantalla
     * @param  array<int, int>  $materiales  materias primas o envases de la operación
     * @return list<int>
     */
    public function autorizados(User $actor, mixed $autorizados, array $materiales): array
    {
        $ids = array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, is_array($autorizados) ? $autorizados : []);
        $ids = array_values(array_intersect(array_unique($ids), $materiales));

        return $ids !== [] && $this->permitida($actor) ? $ids : [];
    }

    /**
     * Lo que la operación usó sin stock registrado, para la auditoría: por producto, el saldo en que quedó. En un
     * material con lote cuenta el saldo «Sin lote», aunque el total siga positivo por unidades vencidas.
     *
     * @param  list<int>  $autorizados
     * @return array<int, string> producto_id => saldo negativo
     */
    public function negativos(OperacionInventario $operacion, array $autorizados): array
    {
        if ($autorizados === []) {
            return [];
        }

        $saldos = [];

        foreach (['movimientos_stock', 'movimientos_stock_lotes'] as $tabla) {
            $saldos += DB::table($tabla)->where('empresa_id', $operacion->empresa_id)->where('operacion_id', $operacion->id)
                ->whereIn('producto_id', $autorizados)->where('cantidad', '<', 0)->where('saldo_posterior', '<', 0)
                ->pluck('saldo_posterior', 'producto_id')->map(fn (mixed $saldo): string => (string) $saldo)->all();
        }

        ksort($saldos);

        return $saldos;
    }
}
