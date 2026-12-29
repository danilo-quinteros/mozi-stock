<?php

namespace App\Domain\Produccion;

use App\Enums\TipoOperacionInventario;
use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\Producto;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Costo promedio ponderado (PPP) de las materias primas y de los productos fabricados (ESPECIFICACION_PRODUCCION.md
 * § 9, PR12):
 *
 *     nuevo = (S × anterior + costo del ingreso) / (S + cantidad)
 *
 * con S = stock total de la empresa (todas las sucursales) antes del ingreso. Si S ≤ 0, el nuevo costo es el del
 * ingreso. Ajustes, traspasos y salidas no lo cambian. Cuentas con Decimal (bcmath), nunca float; 6 decimales.
 *
 * Uso dentro de la transacción del ingreso:
 * 1. bloquear() ANTES de LibroStock::aplicar(): FOR UPDATE sobre las fichas, por id. Como toda operación de stock lee
 *    las fichas con bloqueo compartido antes de bloquear saldos, ninguna otra operación de estos productos avanza
 *    hasta el commit: el stock total que se lee después es exacto y no hay interbloqueos (orden ficha → saldos).
 * 2. ingresar() DESPUÉS de aplicar(): el saldo ya incluye lo ingresado, así que S = saldo − cantidad.
 *
 * Anular o corregir una compra (29/12/2026) usa rehacer(): el costo queda como si la compra equivocada no hubiera
 * existido o, si se corrigió, como si la corregida hubiera entrado en su lugar.
 */
final class CostoPromedio
{
    /**
     * Bloquea con FOR UPDATE, en una sola pasada por id, todas las fichas de $productoIds y devuelve el costo actual de
     * las que llevan costo promedio: las materias primas (compras) o, con $todas, todas (cierre de una orden de
     * producción, § 9). Bloquear todas en una pasada mantiene un único orden de bloqueo entre compras y órdenes que
     * comparten fichas (sin interbloqueos).
     *
     * @param  list<int>  $productoIds
     * @return array<int, string> producto_id => costo_promedio
     */
    public function bloquear(int $empresaId, array $productoIds, bool $todas = false): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CostoPromedio::bloquear() requiere una transacción abierta.');
        }

        $ids = array_values(array_unique(array_map('intval', $productoIds)));

        if ($ids === []) {
            return [];
        }

        return DB::table('productos')
            ->where('empresa_id', $empresaId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'clase', 'costo_promedio'])
            ->filter(fn (object $fila): bool => $todas || $fila->clase === Producto::CLASE_MATERIA_PRIMA)
            ->mapWithKeys(fn (object $fila): array => [(int) $fila->id => (string) $fila->costo_promedio])
            ->all();
    }

    /**
     * Recalcula el costo de las fichas bloqueadas con lo que ingresó. Una consulta para los saldos y una sentencia
     * UPDATE … CASE para todos los productos.
     *
     * @param  array<int, string>  $bloqueados  resultado de bloquear()
     * @param  list<array{producto_id: int, cantidad: string, importe: string}>  $ingresos  importe = costo total de la línea
     * @return array<int, array{antes: string, despues: string}> cambios, para la auditoría
     */
    public function ingresar(int $empresaId, array $bloqueados, array $ingresos): array
    {
        $porProducto = [];

        foreach ($ingresos as $ingreso) {
            $id = (int) $ingreso['producto_id'];

            if (! isset($bloqueados[$id])) {
                continue;
            }

            $porProducto[$id] ??= ['cantidad' => '0', 'importe' => '0'];
            $porProducto[$id]['cantidad'] = Decimal::sumar($porProducto[$id]['cantidad'], $ingreso['cantidad']);
            $porProducto[$id]['importe'] = Decimal::sumar($porProducto[$id]['importe'], $ingreso['importe'], 6);
        }

        if ($porProducto === []) {
            return [];
        }

        $saldos = DB::table('stock_niveles')
            ->where('empresa_id', $empresaId)
            ->whereIn('producto_id', array_keys($porProducto))
            ->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad) as total')
            ->pluck('total', 'producto_id');
        $cambios = [];

        foreach ($porProducto as $id => $ingreso) {
            if (Decimal::comparar($ingreso['cantidad'], '0') <= 0) {
                continue;
            }

            $antes = $bloqueados[$id];
            $previo = Decimal::restar((string) ($saldos[$id] ?? '0'), $ingreso['cantidad']);
            $cambios[$id] = ['antes' => $antes, 'despues' => self::promedio($previo, $antes, $ingreso['cantidad'], $ingreso['importe'])];
        }

        $this->escribir($empresaId, $cambios);

        return $cambios;
    }

    /**
     * Costo de las fichas bloqueadas sin la compra $retirada (anulación) o con $reemplazo en su lugar (corrección).
     * Se llama antes de marcar la compra como anulada.
     *
     * Vuelve a hacer la cuenta desde la primera compra del producto: en cada compra vigente, con el stock que había
     * antes de ella (los demás movimientos más las compras vigentes anteriores), aplica promedio(). Una compra corregida
     * ocupa el lugar de la primera que reemplazó. Así el resultado es exacto aunque después se haya consumido parte del
     * material o hayan entrado otras compras.
     *
     * Antes comprueba que la misma cuenta, con las compras tal como están, da el costo que tiene la ficha. Si no lo da
     * (el costo también cambió por otra vía: se escribió a mano o salió del cierre de una orden), no se puede rehacer y
     * se aproxima quitando del valor del stock lo que aportó la compra; nunca da un costo negativo.
     *
     * Lo ya producido conserva el costo con el que se aprobó.
     *
     * @param  array<int, string>  $bloqueados  resultado de bloquear()
     * @param  list<array{producto_id: int, cantidad: string, importe: string}>  $reemplazo  importe = costo total de la línea
     * @return array<int, array{antes: string, despues: string}> cambios, para la auditoría
     */
    public function rehacer(int $empresaId, array $bloqueados, Compra $retirada, array $reemplazo = []): array
    {
        $nuevo = [];

        foreach ($reemplazo as $linea) {
            $id = (int) $linea['producto_id'];
            $nuevo[$id] ??= ['cantidad' => '0', 'importe' => '0'];
            $nuevo[$id]['cantidad'] = Decimal::sumar($nuevo[$id]['cantidad'], $linea['cantidad']);
            $nuevo[$id]['importe'] = Decimal::sumar($nuevo[$id]['importe'], $linea['importe'], 6);
        }

        if ($bloqueados === []) {
            return [];
        }

        $ids = array_keys($bloqueados);
        $compras = DB::table('compra_items as ci')
            ->join('compras as c', 'c.id', '=', 'ci.compra_id')
            ->where('ci.empresa_id', $empresaId)->whereIn('ci.producto_id', $ids)
            ->groupBy('ci.producto_id', 'c.id', 'c.operacion_inventario_id', 'c.corrige_compra_id', 'c.anulado_at')
            ->orderBy('c.operacion_inventario_id')
            ->selectRaw('ci.producto_id, c.id, c.operacion_inventario_id AS operacion, c.corrige_compra_id, c.anulado_at, SUM(ci.cantidad) AS cantidad, SUM(ci.subtotal) AS importe')
            ->get();
        $lugares = $this->lugares($empresaId, [$retirada->id => $retirada->corrige_compra_id]
            + $compras->mapWithKeys(fn (object $c): array => [(int) $c->id => $c->corrige_compra_id === null ? null : (int) $c->corrige_compra_id])->all());
        $iniciales = $this->costosIniciales($empresaId, $compras->groupBy('producto_id')->map(fn ($filas): int => (int) $filas->firstOrFail()->id)->all());
        $movimientos = [];
        $filas = DB::table('movimientos_stock as m')
            ->join('operaciones_inventario as o', 'o.id', '=', 'm.operacion_id')
            ->where('m.empresa_id', $empresaId)->whereIn('m.producto_id', $ids)->where('o.tipo', '<>', TipoOperacionInventario::Compra->value)
            ->groupBy('m.producto_id', 'm.operacion_id')->orderBy('m.operacion_id')
            ->selectRaw('m.producto_id, m.operacion_id AS operacion, SUM(m.cantidad) AS cantidad')
            ->get();

        foreach ($filas as $fila) {
            $movimientos[(int) $fila->producto_id][] = ['operacion' => (int) $fila->operacion, 'cantidad' => (string) $fila->cantidad];
        }

        $lugar = $lugares[$retirada->id] ?? $retirada->operacion_inventario_id;
        $cambios = [];

        foreach ($bloqueados as $id => $actual) {
            $como = [];
            $retiradaLinea = null;

            foreach ($compras->where('producto_id', $id) as $compra) {
                $entrada = ['operacion' => $lugares[(int) $compra->id] ?? (int) $compra->operacion, 'cantidad' => (string) $compra->cantidad, 'importe' => (string) $compra->importe];

                if ((int) $compra->id === $retirada->id) {
                    $retiradaLinea = $entrada;
                } elseif ($compra->anulado_at === null) {
                    $como[] = $entrada;
                }
            }

            if ($retiradaLinea === null && ! isset($nuevo[$id])) {
                continue;
            }

            $otros = $movimientos[$id] ?? [];
            $inicial = $iniciales[$id] ?? ($como === [] && $retiradaLinea === null ? $actual : '0');
            $antes = $retiradaLinea === null ? $como : [...$como, $retiradaLinea];
            $despues = isset($nuevo[$id]) ? [...$como, ['operacion' => $lugar] + $nuevo[$id]] : $como;
            [$comprobado, $stock] = self::recorrer($inicial, $antes, $otros);
            $costo = Decimal::comparar($comprobado, $actual, 6) === 0
                ? self::recorrer($inicial, $despues, $otros)[0]
                : self::aproximar($stock, $actual, $retiradaLinea, $nuevo[$id] ?? null);

            // Lo que trae la corregida se anota siempre: si es su primera compra, de ahí sale su costo inicial.
            if (isset($nuevo[$id]) || Decimal::comparar($costo, $actual, 6) !== 0) {
                $cambios[$id] = ['antes' => $actual, 'despues' => $costo];
            }
        }

        $this->escribir($empresaId, $cambios);

        return $cambios;
    }

    /**
     * Costo y stock al final de esas compras, con los demás movimientos intercalados en su orden.
     *
     * @param  list<array{operacion: int, cantidad: string, importe: string}>  $compras
     * @param  list<array{operacion: int, cantidad: string}>  $otros  en orden de operación
     * @return array{0: string, 1: string}
     */
    private static function recorrer(string $costo, array $compras, array $otros): array
    {
        usort($compras, fn (array $a, array $b): int => $a['operacion'] <=> $b['operacion']);
        $stock = '0';
        $i = 0;

        foreach ($compras as $compra) {
            for (; $i < count($otros) && $otros[$i]['operacion'] < $compra['operacion']; $i++) {
                $stock = Decimal::sumar($stock, $otros[$i]['cantidad']);
            }

            if (Decimal::comparar($compra['cantidad'], '0') > 0) {
                $costo = self::promedio($stock, $costo, $compra['cantidad'], $compra['importe']);
            }

            $stock = Decimal::sumar($stock, $compra['cantidad']);
        }

        for (; $i < count($otros); $i++) {
            $stock = Decimal::sumar($stock, $otros[$i]['cantidad']);
        }

        return [$costo, $stock];
    }

    /**
     * Quita del valor del stock (stock × costo) lo que aportó la compra y suma la corregida. Si lo que queda no permite
     * separarlo (ya se usó), vale el costo de la compra corregida o, al anular, el último conocido.
     *
     * @param  array{operacion: int, cantidad: string, importe: string}|null  $retirada
     * @param  array{cantidad: string, importe: string}|null  $nueva
     */
    private static function aproximar(string $stock, string $actual, ?array $retirada, ?array $nueva): string
    {
        $costo = $actual;

        if ($retirada !== null) {
            $valor = Decimal::restar(Decimal::multiplicar($stock, $actual, 9), $retirada['importe'], 9);
            $stock = Decimal::restar($stock, $retirada['cantidad']);

            if (Decimal::comparar($stock, '0') > 0 && Decimal::comparar($valor, '0', 9) > 0) {
                $costo = Decimal::redondear(Decimal::dividir($valor, $stock, 8), 6);
            } else {
                $stock = '0';
            }
        }

        return $nueva === null || Decimal::comparar($nueva['cantidad'], '0') <= 0 ? $costo : self::promedio($stock, $costo, $nueva['cantidad'], $nueva['importe']);
    }

    /**
     * Lugar en la cuenta de cada compra que reemplaza a otra: la operación de la primera de la cadena.
     *
     * @param  array<int, int|null>  $reemplazos  compra => compra que corrige
     * @return array<int, int> compra => operación de inventario
     */
    private function lugares(int $empresaId, array $reemplazos): array
    {
        $pendientes = array_filter($reemplazos);
        $lugares = [];

        while ($pendientes !== []) {
            $anteriores = DB::table('compras')->where('empresa_id', $empresaId)->whereIn('id', array_values(array_unique($pendientes)))
                ->get(['id', 'corrige_compra_id', 'operacion_inventario_id'])->keyBy('id');
            $siguientes = [];

            foreach ($pendientes as $compraId => $anteriorId) {
                $anterior = $anteriores->get($anteriorId) ?? throw new LogicException("La compra {$compraId} corrige a otra que no existe.");

                if ($anterior->corrige_compra_id === null) {
                    $lugares[$compraId] = (int) $anterior->operacion_inventario_id;
                } else {
                    $siguientes[$compraId] = (int) $anterior->corrige_compra_id;
                }
            }

            $pendientes = $siguientes;
        }

        return $lugares;
    }

    /**
     * Costo que tenía cada producto antes de su primera compra (el inicial, si se escribió), de la auditoría.
     *
     * @param  array<int|string, int>  $primeras  producto_id => id de su primera compra
     * @return array<int, string>
     */
    private function costosIniciales(int $empresaId, array $primeras): array
    {
        if ($primeras === []) {
            return [];
        }

        $registros = Auditoria::query()->where('empresa_id', $empresaId)->where('entidad', class_basename(Compra::class))
            ->whereIn('entidad_id', array_values(array_unique($primeras)))->where('accion', 'compra.registrada')
            ->get(['entidad_id', 'despues'])->keyBy('entidad_id');
        $costos = [];

        foreach ($primeras as $productoId => $compraId) {
            $antes = $registros->get($compraId)?->despues['costo_promedio'][$productoId]['antes'] ?? null;

            if (is_string($antes)) {
                $costos[(int) $productoId] = $antes;
            }
        }

        return $costos;
    }

    /**
     * (S × anterior + importe) / (S + cantidad); con S ≤ 0, importe / cantidad. Redondeo comercial a 6 decimales
     * (bcdiv solo trunca). Pública para las pruebas de céntimos.
     *
     * Un ingreso a Bs 0 (bonificación) sin stock previo conserva el costo que ya se conocía: reemplazarlo por 0 dejaría
     * a producción sin costo. Con stock previo sí baja el promedio, porque esas unidades entraron gratis.
     */
    public static function promedio(string $stockPrevio, string $costoAnterior, string $cantidad, string $importe): string
    {
        if (Decimal::comparar($stockPrevio, '0') <= 0) {
            if (Decimal::comparar($importe, '0', 6) <= 0) {
                return $costoAnterior;
            }

            return Decimal::redondear(Decimal::dividir($importe, $cantidad, 8), 6);
        }

        $valorPrevio = Decimal::multiplicar($stockPrevio, $costoAnterior, 9);

        return Decimal::redondear(Decimal::dividir(Decimal::sumar($valorPrevio, $importe, 9), Decimal::sumar($stockPrevio, $cantidad), 8), 6);
    }

    /**
     * @param  array<int, array{antes: string, despues: string}>  $cambios
     */
    private function escribir(int $empresaId, array $cambios): void
    {
        if ($cambios === []) {
            return;
        }

        $casos = implode(' ', array_fill(0, count($cambios), 'WHEN ? THEN ?'));
        $valores = [];

        foreach ($cambios as $id => $cambio) {
            array_push($valores, $id, $cambio['despues']);
        }

        $marcadores = implode(',', array_fill(0, count($cambios), '?'));
        DB::update(
            "UPDATE productos SET costo_promedio = CASE id {$casos} END, updated_at = ? WHERE empresa_id = ? AND id IN ({$marcadores})",
            [...$valores, Carbon::now(), $empresaId, ...array_keys($cambios)],
        );
    }
}
