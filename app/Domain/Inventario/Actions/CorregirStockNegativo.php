<?php

namespace App\Domain\Inventario\Actions;

use App\Domain\Inventario\Consultas\StockNegativo;
use App\Domain\Inventario\DatosLote;
use App\Domain\Inventario\LibroLotes;
use App\Domain\Inventario\LibroStock;
use App\Domain\Tenancy\ResolverSucursal;
use App\Enums\TipoOperacionInventario;
use App\Models\OperacionInventario;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Corrige un stock negativo por conteo: el usuario escribe cuántas unidades hay de verdad y el servidor calcula el
 * ajuste (con −2 en el sistema y 5 contadas, suma 7). Es un ajuste normal de RegistrarAjuste, con su nota, permiso y
 * movimiento en el historial.
 *
 * Un producto con lote vendido, o usado en producción, sin stock registrado tiene lo que faltaba en «Sin lote», bajo cero:
 * el mismo ajuste lo deja en cero y lo contado entra al lote que se indique. Sin unidades contadas no hace falta lote. Se
 * puede corregir aunque el total no sea negativo, porque las unidades vencidas del estante también suman (StockNegativo).
 *
 * La diferencia se calcula sobre el saldo que el usuario vio al contar ($saldo_visto): si cambió mientras tanto por
 * otra venta o una compra, no se guarda nada y se pide revisar.
 */
final class CorregirStockNegativo
{
    public function __construct(
        private readonly RegistrarAjuste $ajustes,
        private readonly LibroStock $libro,
        private readonly LibroLotes $lotes,
        private readonly ResolverSucursal $resolverSucursal,
    ) {}

    /**
     * @param  array{sucursal_id: int|null, producto_id: int, saldo_visto: string, contado: string, nota: string, clave: string, lote?: string, vencimiento?: string}  $datos
     */
    public function ejecutar(User $actor, array $datos): OperacionInventario
    {
        Gate::forUser($actor)->authorize('create', OperacionInventario::class);
        $empresaId = (int) $actor->empresa_id;

        // Un reintento con la misma clave ya cambió el saldo: devuelve el ajuste registrado.
        if (($previa = $this->libro->existente($empresaId, $datos['clave'])) !== null) {
            return $previa;
        }

        $sucursal = $this->resolverSucursal->paraOperacion($actor, $datos['sucursal_id']);
        $contado = Decimal::normalizar($datos['contado'], Decimal::ESCALA_CANTIDAD);

        if ($contado === null || Decimal::comparar($contado, '0') < 0) {
            throw ValidationException::withMessages(['contado' => __('Escribe cuántos hay de verdad: 0 o más.')]);
        }

        $saldo = (string) (DB::table('stock_niveles')->where('empresa_id', $empresaId)->where('sucursal_id', $sucursal->id)
            ->where('producto_id', $datos['producto_id'])->value('cantidad') ?? '0');

        $conLote = $this->lotes->productosConLote($empresaId, [$datos['producto_id']]) !== [];
        $sinLote = $conLote ? StockNegativo::sinLote($empresaId, $sucursal->id, $datos['producto_id']) : '0';

        if (Decimal::comparar($saldo, '0') >= 0 && Decimal::comparar($sinLote, '0') >= 0) {
            throw ValidationException::withMessages(['contado' => __('Este producto ya no tiene stock negativo.')]);
        }

        if (Decimal::comparar($saldo, $datos['saldo_visto']) !== 0) {
            throw ValidationException::withMessages(['contado' => __('El stock cambió mientras contabas: ahora es :saldo. Revisa la cantidad y guarda otra vez.', [
                'saldo' => Decimal::formatear($saldo),
            ])]);
        }

        if ($conLote) {
            return $this->conLote($actor, $empresaId, $sucursal->id, $datos, $contado, $saldo, Decimal::restar('0', $sinLote));
        }

        return $this->ajustes->ejecutar($actor, [
            'tipo' => TipoOperacionInventario::Ajuste->value,
            'direccion' => 'sumar',
            'sucursal_id' => $sucursal->id,
            'nota' => $datos['nota'],
            'lineas' => [$datos['producto_id'] => Decimal::restar($contado, $saldo)],
            'clave' => $datos['clave'],
        ]);
    }

    /**
     * @param  array{producto_id: int, nota: string, clave: string, lote?: string, vencimiento?: string}  $datos
     * @param  string  $faltaba  lo que está «Sin lote» bajo cero, en positivo
     */
    private function conLote(User $actor, int $empresaId, int $sucursalId, array $datos, string $contado, string $saldo, string $faltaba): OperacionInventario
    {
        $nota = trim($datos['nota']);

        if ($nota === '' || mb_strlen($nota) > 250) {
            throw ValidationException::withMessages(['nota' => __('Escribe una nota de hasta 250 caracteres que explique el movimiento.')]);
        }

        // Lo que el sistema tiene en lotes con número (vencidos: lo vigente ya habría cubierto lo que falta).
        $enLotes = Decimal::sumar($saldo, $faltaba);
        $entra = Decimal::restar($contado, $enLotes);

        if (Decimal::comparar($entra, '0') < 0) {
            throw ValidationException::withMessages(['contado' => __('Hay :cantidad en lotes vencidos. Cuéntalas también, o primero dales de baja en Ajustes → Salida → Vencido.', [
                'cantidad' => Decimal::formatear($enLotes),
            ])]);
        }

        // Valida que el producto siga activo y que la cantidad respete su unidad, con el mismo criterio que un ajuste.
        $nombre = $this->libro->prepararLista($empresaId, [['producto_id' => $datos['producto_id'], 'cantidad' => Decimal::restar($contado, $saldo)]])[0]['nombre'];
        $cambio = ['sucursal_id' => $sucursalId, 'producto_id' => $datos['producto_id'], 'nombre' => $nombre];
        $cambios = [$cambio + ['cantidad' => $faltaba]];

        if (Decimal::comparar($entra, '0') > 0) {
            $errores = [];
            $lote = DatosLote::leer($nombre, $datos['lote'] ?? null, $datos['vencimiento'] ?? null, $errores);

            if ($lote === null) {
                throw ValidationException::withMessages(['lineas' => $errores]);
            }

            $cambios[] = $cambio + ['cantidad' => $entra, 'lote' => $lote];
        }

        return $this->libro->registrar($actor, [
            'tipo' => TipoOperacionInventario::Ajuste, 'motivo' => null, 'sucursal_id' => $sucursalId, 'sucursal_destino_id' => null,
            'nota' => $nota, 'clave' => $datos['clave'],
        ], $cambios);
    }
}
