<?php

namespace App\Domain\Compras\Actions;

use App\Domain\Produccion\CostoPromedio;
use App\Models\Compra;
use App\Models\User;
use App\Support\MotivoAnulacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Corrección de una compra (decisión del propietario, 29/12/2026; permiso compras.corregir): registra la corregida y
 * anula la equivocada en una sola transacción, o ninguna de las dos. Nunca cuentan ambas.
 *
 * La corregida entra primero y la equivocada sale después: si solo cambian el precio o el proveedor, el stock termina
 * igual aunque ya se haya usado parte. La corregida es una compra nueva, con su número y la fecha de hoy, unida a la
 * que reemplaza (corrige_compra_id); una compra corregida se puede volver a corregir.
 *
 * Dinero: vuelve lo pagado por la equivocada y sale lo de la corregida, hoy y por la misma caja elegida (si cambia la
 * sucursal, cada una por la suya). Repetir la clave no repite la corrección.
 */
final class CorregirCompra
{
    public function __construct(
        private readonly RegistrarCompra $registrar,
        private readonly AnularCompra $anular,
        private readonly CostoPromedio $costos,
    ) {}

    /**
     * @param  array{motivo: string|null, sucursal_id: int|null, proveedor_id: int|null, referencia: string|null, lineas: array<int|string, array<string, mixed>>, condicion?: string|null, pagado?: string|null, vencimiento?: string|null, metodo: string|null, efectivo: string|null, electronico: string|null, externo?: bool, turno_id?: int|null, clave: string}  $datos
     */
    public function ejecutar(User $actor, Compra $compra, array $datos): Compra
    {
        Gate::forUser($actor)->authorize('anular', $compra);
        $motivo = MotivoAnulacion::validar($datos['motivo']);

        return DB::transaction(function () use ($actor, $compra, $datos, $motivo): Compra {
            $equivocada = $this->anular->bloquear($compra);

            // La misma confirmación otra vez (doble clic, reintento).
            if ($equivocada->reemplazo?->clave_idempotencia === $datos['clave']) {
                return $equivocada->reemplazo;
            }

            $cuenta = $this->anular->cuentaSinPagos($equivocada);
            // Todas las fichas, de una vez y antes que los saldos: las de la equivocada y las de la corregida.
            $this->costos->bloquear($equivocada->empresa_id, [
                ...AnularCompra::productos($equivocada),
                ...array_map(fn (array $linea): int => is_numeric($linea['producto_id'] ?? null) ? (int) $linea['producto_id'] : 0, array_values($datos['lineas'])),
            ]);
            $corregida = $this->registrar->ejecutar($actor, $datos, $equivocada);

            // La clave ya era de otra compra: RegistrarCompra la devolvió sin registrar nada.
            if ($corregida->corrige_compra_id !== $equivocada->id) {
                throw ValidationException::withMessages(['lineas' => __('La compra no tiene una clave válida. Recarga la página.')]);
            }

            // El turno elegido es de la sucursal de la corregida; si cambió, la equivocada usa el de la suya.
            $this->anular->revertir($actor, $equivocada, $cuenta, $motivo, [
                'externo' => (bool) ($datos['externo'] ?? false),
                'turno_id' => $corregida->sucursal_id === $equivocada->sucursal_id ? ($datos['turno_id'] ?? null) : null,
            ], $corregida);

            return $corregida;
        }, attempts: 3);
    }
}
