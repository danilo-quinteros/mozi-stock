<?php

namespace App\Domain\Compras\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\Caja\CajaOperacion;
use App\Domain\Caja\LibroCaja;
use App\Domain\Inventario\LibroLotes;
use App\Domain\Inventario\LibroStock;
use App\Domain\Produccion\CostoPromedio;
use App\Enums\TipoOperacionInventario;
use App\Models\Compra;
use App\Models\CompraItem;
use App\Models\CuentaPagar;
use App\Models\ListaCompartida;
use App\Models\OperacionInventario;
use App\Models\PagoCuentaPagar;
use App\Models\User;
use App\Support\Decimal;
use App\Support\MotivoAnulacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Anulación de una compra (decisión del propietario, 29/12/2026; permiso compras.corregir). Nada se borra. En una
 * transacción:
 *
 * - saca de la sucursal lo que la compra ingresó (operación de compra con motivo «anulacion_compra», serie ANC); con
 *   lote, del mismo lote. Si ya se usó o vendió y no alcanza, no se anula;
 * - devuelve lo pagado al registrarla, por medio y con la fecha y hora actuales (origen «anulacion_compra»). El día de
 *   la compra y los arqueos cerrados no cambian;
 * - anula su cuenta por pagar. Si tiene pagos vigentes, primero hay que anularlos;
 * - rehace el costo promedio como si la compra no hubiera existido (CostoPromedio::rehacer). Lo ya producido conserva el
 *   suyo;
 * - deja libre la lista de Cyclone de la que vino, si vino de una.
 *
 * Anular dos veces no hace nada. Orden de bloqueo: compra → cuenta por pagar → fichas → saldos → turno.
 */
final class AnularCompra
{
    public const SERIE = 'ANC';

    public const ORIGEN_CAJA = 'anulacion_compra';

    public function __construct(
        private readonly LibroStock $libro,
        private readonly LibroLotes $lotes,
        private readonly CajaOperacion $cajas,
        private readonly LibroCaja $caja,
        private readonly CostoPromedio $costos,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array{motivo: string|null, externo?: bool, turno_id?: int|null}  $datos
     */
    public function ejecutar(User $actor, Compra $compra, array $datos): Compra
    {
        Gate::forUser($actor)->authorize('anular', $compra);
        $motivo = MotivoAnulacion::validar($datos['motivo'] ?? null);

        return DB::transaction(function () use ($actor, $compra, $datos, $motivo): Compra {
            $bloqueada = $this->bloquear($compra);

            if ($bloqueada->estaAnulado()) {
                return $bloqueada;
            }

            $cuenta = $this->cuentaSinPagos($bloqueada);
            $materias = $this->costos->bloquear($bloqueada->empresa_id, self::productos($bloqueada));
            $costos = $this->costos->rehacer($bloqueada->empresa_id, $materias, $bloqueada);

            return $this->revertir($actor, $bloqueada, $cuenta, $motivo, $datos, costos: $costos);
        }, attempts: 3);
    }

    /** La compra, con sus líneas, bloqueada hasta el final de la transacción. */
    public function bloquear(Compra $compra): Compra
    {
        return Compra::query()->with('items')->whereKey($compra->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Su cuenta por pagar bloqueada (null si se pagó entera). Con pagos vigentes no se sigue: ese dinero ya salió y se
     * devuelve anulando cada pago, en su propia pantalla.
     */
    public function cuentaSinPagos(Compra $compra): ?CuentaPagar
    {
        $cuenta = CuentaPagar::query()->where('compra_id', $compra->id)->lockForUpdate()->first();
        $compra->setRelation('cuentaPagar', $cuenta);

        if (($impedimento = self::impedimento($compra)) !== null) {
            throw ValidationException::withMessages(['lineas' => $impedimento]);
        }

        return $cuenta;
    }

    /**
     * @return list<int> productos de sus líneas, sin repetir
     */
    public static function productos(Compra $compra): array
    {
        return array_values($compra->items->map(fn (CompraItem $item): int => $item->producto_id)->unique()->all());
    }

    /** Por qué una compra no se puede corregir ni anular, o null si se puede. */
    public static function impedimento(Compra $compra): ?string
    {
        if ($compra->estaAnulado()) {
            return $compra->reemplazo === null
                ? (string) __('La compra :codigo ya está anulada.', ['codigo' => $compra->codigo()])
                : (string) __('La compra :codigo ya se corrigió: la reemplaza :reemplazo.', ['codigo' => $compra->codigo(), 'reemplazo' => $compra->reemplazo->codigo()]);
        }

        return $compra->cuentaPagar !== null && PagoCuentaPagar::query()->where('cuenta_pagar_id', $compra->cuentaPagar->id)->whereNull('anulado_at')->exists()
            ? (string) __('Su deuda :cuenta ya tiene pagos. Anúlalos primero en Cuentas por pagar y vuelve a intentarlo.', ['cuenta' => $compra->cuentaPagar->codigo()])
            : null;
    }

    /**
     * Parte común de anular y corregir: stock, dinero, deuda, lista y marca de anulada. Dentro de la transacción del
     * llamador, con la compra y su cuenta bloqueadas y el costo promedio ya rehecho.
     *
     * @param  array{externo?: bool, turno_id?: int|null}  $datos  caja a la que vuelve el efectivo
     * @param  Compra|null  $reemplazo  la compra corregida, ya registrada
     * @param  array<int, array{antes: string, despues: string}>  $costos  para la auditoría
     */
    public function revertir(User $actor, Compra $compra, ?CuentaPagar $cuenta, string $motivo, array $datos, ?Compra $reemplazo = null, array $costos = []): Compra
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Una compra solo se revierte dentro de una transacción.');
        }

        $ahora = Carbon::now();
        $operacion = $this->sacar($actor, $compra, $reemplazo, [
            'tipo' => TipoOperacionInventario::Compra,
            'motivo' => 'anulacion_compra',
            'sucursal_id' => $compra->sucursal_id,
            'sucursal_destino_id' => null,
            'nota' => mb_substr($compra->codigo().' · '.$motivo, 0, 250),
            'clave' => (string) Str::uuid(),
            'serie' => self::SERIE,
            // Corregir solo el precio o el proveedor no cambia el stock: se permite aunque ya estuviera bajo cero.
            'sin_stock' => $reemplazo === null ? [] : $this->sinReducir($compra, $reemplazo),
        ] + ($reemplazo === null ? [] : ['compensar' => self::productos($compra)]), $this->salidas($compra));

        if (Decimal::comparar($compra->pagado, '0', Decimal::ESCALA_DINERO) > 0) {
            $caja = $this->cajas->resolver($actor, $compra->sucursal_id, $compra->monto_efectivo, (bool) ($datos['externo'] ?? false),
                'externo', isset($datos['turno_id']) ? (int) $datos['turno_id'] : null);
            $this->caja->registrar($actor, $compra->sucursal_id, 'ingreso',
                ['efectivo' => $compra->monto_efectivo, 'electronico' => $compra->monto_electronico], self::ORIGEN_CAJA, $compra->id, $ahora,
                $caja['caja_id'], $caja['turno_id']);
        }

        if ($cuenta !== null && ! $cuenta->estaAnulado()) {
            $cuenta->anulado_at = $ahora;
            $cuenta->anulado_por = $actor->id;
            $cuenta->motivo_anulacion = $motivo;
            $cuenta->save();

            $this->auditor->registrar('cuenta_pagar.anulada', $cuenta, $actor, $cuenta->empresa_id, despues: [
                'cuenta' => $cuenta->codigo(), 'importe' => $cuenta->importe(), 'saldo_pendiente' => $cuenta->saldo_pendiente,
                'motivo' => $compra->codigo().' · '.$motivo,
            ]);
        }

        // La lista de Cyclone sigue a la compra corregida o, si solo se anuló, queda libre para convertirse otra vez.
        $lista = ListaCompartida::query()->where('empresa_distribuidora_id', $compra->empresa_id)->where('compra_id', $compra->id)->lockForUpdate()->first();

        if ($lista !== null) {
            $lista->compra_id = $reemplazo?->id;
            $lista->actualizado_por = $actor->id;
            $lista->save();
        }

        $compra->anulado_at = $ahora;
        $compra->anulado_por = $actor->id;
        $compra->motivo_anulacion = $motivo;
        $compra->operacion_anulacion_id = $operacion->id;
        $compra->save();

        $this->auditor->registrar($reemplazo === null ? 'compra.anulada' : 'compra.corregida', $compra, $actor, $compra->empresa_id, despues: [
            'compra' => $compra->codigo(), 'motivo' => $motivo, 'total' => $compra->total, 'pagado' => $compra->pagado,
            'operacion' => $operacion->codigo(), 'cuenta_pagar' => $cuenta?->codigo(), 'externo' => $caja['externo'] ?? null, 'turno_caja_id' => $caja['turno_id'] ?? null,
        ] + ($reemplazo === null ? [] : ['reemplazo' => $reemplazo->codigo()])
          + ($lista === null ? [] : ['lista' => $lista->codigo])
          + ($costos === [] ? [] : ['costo_promedio' => $costos]));

        return $compra;
    }

    /**
     * LibroStock decide si alcanza; aquí solo se explica el porqué en vez del aviso general de falta de stock.
     *
     * @param  array{tipo: TipoOperacionInventario, motivo: string|null, sucursal_id: int, sucursal_destino_id: int|null, nota: string|null, clave: string, serie?: string, sin_stock?: list<int>, compensar?: list<int>}  $cabecera
     * @param  list<array{sucursal_id: int, producto_id: int, cantidad: string, nombre: string, lote_id?: int}>  $salidas
     */
    private function sacar(User $actor, Compra $compra, ?Compra $reemplazo, array $cabecera, array $salidas): OperacionInventario
    {
        try {
            return $this->libro->aplicar($actor, $cabecera, $salidas);
        } catch (ValidationException $e) {
            $mensajes = $e->errors()['lineas'] ?? [];

            if (($mensajes[0] ?? null) !== __('No hay stock suficiente; no se guardó ningún cambio.')) {
                throw $e;
            }

            throw ValidationException::withMessages(['lineas' => [$reemplazo === null
                ? __('No se puede anular: ya se usó, vendió o traspasó parte de lo que ingresó :codigo. Si solo está mal el precio o el proveedor, usa Corregir.', ['codigo' => $compra->codigo()])
                : __('No se puede corregir así: ya se usó, vendió o traspasó parte de lo que ingresó :codigo. Deja la cantidad y el lote que tenía, o al menos lo que ya se usó.', ['codigo' => $compra->codigo()]),
                ...array_slice($mensajes, 1)]]);
        }
    }

    /**
     * Lo que ingresó cada línea, con signo contrario y desde su mismo lote. Una línea de antes de que el producto se
     * llevara por lote sale del stock «sin lote», donde quedó.
     *
     * @return list<array{sucursal_id: int, producto_id: int, cantidad: string, nombre: string, lote_id?: int}>
     */
    private function salidas(Compra $compra): array
    {
        $ids = self::productos($compra);
        $sinControl = DB::table('productos')->where('empresa_id', $compra->empresa_id)->whereIn('id', $ids)->where('controla_stock', false)->pluck('nombre');

        if ($sinControl->isNotEmpty()) {
            throw ValidationException::withMessages(['lineas' => __('Ya no llevan control de stock: :productos. No se puede sacar lo que ingresó esta compra.', ['productos' => $sinControl->implode(', ')])]);
        }

        $conLote = $this->lotes->productosConLote($compra->empresa_id, $ids);

        return array_values($compra->items->map(function (CompraItem $item) use ($compra, $conLote): array {
            $loteId = ! isset($conLote[$item->producto_id]) ? null : ($item->lote_id ?? $this->lotes->loteRegularizacion($compra->empresa_id, $item->producto_id));

            return ['sucursal_id' => $compra->sucursal_id, 'producto_id' => $item->producto_id, 'cantidad' => Decimal::restar('0', $item->cantidad), 'nombre' => $item->descripcion]
                + ($loteId === null ? [] : ['lote_id' => $loteId]);
        })->all());
    }

    /**
     * Productos de los que la corregida ingresa, en la misma sucursal, tanto o más que la anulada.
     *
     * @return list<int>
     */
    private function sinReducir(Compra $compra, Compra $reemplazo): array
    {
        if ($compra->sucursal_id !== $reemplazo->sucursal_id) {
            return [];
        }

        $suma = fn (Compra $c): array => $c->items->groupBy('producto_id')
            ->map(fn ($items): string => $items->reduce(fn (string $total, CompraItem $i): string => Decimal::sumar($total, $i->cantidad), '0'))->all();
        $nuevas = $suma($reemplazo);

        return array_keys(array_filter($suma($compra), fn (string $cantidad, int|string $id): bool => isset($nuevas[$id]) && Decimal::comparar($nuevas[$id], $cantidad) >= 0, ARRAY_FILTER_USE_BOTH));
    }
}
