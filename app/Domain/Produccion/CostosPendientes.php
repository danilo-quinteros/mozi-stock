<?php

namespace App\Domain\Produccion;

use App\Domain\Auditoria\Auditor;
use App\Models\Producto;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Costo obligatorio en producción (decisión del propietario, 29/12/2026): un material con costo 0 daría un producto con
 * un costo falso, así que ni una orden se aprueba ni un envasado se registra hasta que cada material tenga su costo o
 * alguien confirme que es gratis (p. ej. agua). El dato se escribe en la misma ventana y se guarda en la ficha, así no
 * se vuelve a pedir. Desde la siguiente compra, el costo promedio lo calcula el sistema como siempre (CostoPromedio).
 *
 * Las órdenes que ya se aprobaron con costo 0 no se corrigen.
 */
final class CostosPendientes
{
    /** Máximo de un costo: DECIMAL(18,6). */
    private const MAXIMO = '999999999999';

    public function __construct(private readonly Auditor $auditor) {}

    /**
     * Para las pantallas: materiales sin costo ni confirmación de que son gratis, con el último costo pagado en una
     * compra como propuesta (null si nunca se compró). Una consulta, o tres si falta alguno.
     *
     * @param  array<int, int>  $productoIds
     * @return array<int, string|null> producto_id => costo propuesto
     */
    public static function de(int $empresaId, array $productoIds): array
    {
        if ($productoIds === []) {
            return [];
        }

        $ids = DB::table('productos')->where('empresa_id', $empresaId)->whereIn('id', $productoIds)
            ->where('costo_promedio', 0)->where('sin_costo', false)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if ($ids === []) {
            return [];
        }

        // La última línea de compra pagada (y no anulada) de cada uno, por el índice (empresa_id, producto_id) de compra_items.
        $ultimas = DB::table('compra_items as ci')->join('compras as c', 'c.id', '=', 'ci.compra_id')
            ->where('ci.empresa_id', $empresaId)->whereIn('ci.producto_id', $ids)->where('ci.costo_unitario', '>', 0)->whereNull('c.anulado_at')
            ->groupBy('ci.producto_id')->selectRaw('MAX(ci.id) as id')->pluck('id')->all();
        $costos = $ultimas === [] ? collect() : DB::table('compra_items')->where('empresa_id', $empresaId)->whereIn('id', $ultimas)->pluck('costo_unitario', 'producto_id');
        $pendientes = [];

        foreach ($ids as $id) {
            $pendientes[$id] = $costos->has($id) ? Decimal::simple((string) $costos[$id]) : null;
        }

        return $pendientes;
    }

    /**
     * Dentro de la transacción, con las fichas bloqueadas por CostoPromedio::bloquear(): guarda el costo escrito de los
     * materiales que no tienen, o que son gratis, y devuelve los costos que valen para la operación. Si queda alguno
     * sin resolver, no se guarda nada. Lo escrito para un material que ya tiene costo se ignora (otra persona lo
     * completó o entró una compra).
     *
     * @param  array<int, string>  $bloqueados  producto_id => costo_promedio
     * @param  array<int, string>  $materiales  producto_id => nombre, solo los que consume la operación
     * @param  mixed  $costos  producto_id => costo escrito
     * @param  mixed  $gratis  ids confirmados como «No tiene costo»
     * @return array<int, string> $bloqueados con los costos completados
     */
    public function completar(User $actor, array $bloqueados, array $materiales, mixed $costos, mixed $gratis): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CostosPendientes::completar() requiere una transacción abierta.');
        }

        $sinCosto = array_keys(array_filter(array_intersect_key($bloqueados, $materiales), fn (string $costo): bool => Decimal::comparar($costo, '0', 6) === 0));

        if ($sinCosto === []) {
            return $bloqueados;
        }

        $fichas = Producto::query()->whereKey($sinCosto)->where('sin_costo', false)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $costos = is_array($costos) ? $costos : [];
        $gratis = array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, is_array($gratis) ? $gratis : []);
        $errores = [];

        foreach ($fichas as $id => $ficha) {
            if (in_array($id, $gratis, true)) {
                $ficha->sin_costo = true;

                continue;
            }

            $texto = is_scalar($costos[$id] ?? null) ? trim((string) $costos[$id]) : '';
            $costo = Decimal::normalizar($texto, 6);

            if ($texto === '' || ($costo !== null && Decimal::comparar($costo, '0', 6) === 0)) {
                $errores["costos.{$id}"] = __(':materia no tiene costo. Escríbelo o marca «No tiene costo».', ['materia' => $materiales[$id]]);
            } elseif ($costo === null || Decimal::comparar($costo, '0', 6) < 0 || Decimal::comparar($costo, self::MAXIMO, 6) > 0) {
                $errores["costos.{$id}"] = __('Ingresa un costo válido en Bs, mayor que 0 (hasta 6 decimales).');
            } else {
                $ficha->costo_promedio = $costo;
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        foreach ($fichas as $id => $ficha) {
            $ficha->save();
            $bloqueados[$id] = (string) $ficha->costo_promedio;
            $this->auditor->registrar($ficha->sin_costo ? 'producto.sin_costo' : 'producto.costo_registrado', $ficha, $actor, $ficha->empresa_id,
                ['costo_promedio' => '0.000000', 'sin_costo' => false], ['costo_promedio' => (string) $ficha->costo_promedio, 'sin_costo' => $ficha->sin_costo]);
        }

        return $bloqueados;
    }
}
