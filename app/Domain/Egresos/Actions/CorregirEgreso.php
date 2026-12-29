<?php

namespace App\Domain\Egresos\Actions;

use App\Models\Egreso;
use App\Models\User;
use App\Support\MotivoAnulacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Corrección de un egreso (decisión del propietario, 29/12/2026; permiso egresos.corregir): registra el corregido y
 * anula el equivocado en una sola transacción, o ninguno de los dos. Nunca cuentan ambos.
 *
 * El corregido es un egreso nuevo, con su número y la fecha de hoy, unido al que reemplaza (corrige_egreso_id); se puede
 * volver a corregir. Dinero: vuelve lo pagado por el equivocado y sale lo del corregido, hoy y por la misma caja elegida
 * (si cambia la sucursal, cada uno por la suya). Repetir la clave no repite la corrección.
 */
final class CorregirEgreso
{
    public function __construct(
        private readonly RegistrarEgreso $registrar,
        private readonly AnularEgreso $anular,
    ) {}

    /**
     * @param  array{motivo: string|null, sucursal_id: int|null, categoria_id: int|null, descripcion: string, metodo: string|null, monto: string|null, proveedor_id?: int|null, condicion?: string|null, pagado?: string|null, efectivo?: string|null, electronico?: string|null, vencimiento?: string|null, externo?: bool, turno_id?: int|null, clave: string}  $datos
     */
    public function ejecutar(User $actor, Egreso $egreso, array $datos): Egreso
    {
        Gate::forUser($actor)->authorize('anular', $egreso);
        $motivo = MotivoAnulacion::validar($datos['motivo']);

        return DB::transaction(function () use ($actor, $egreso, $datos, $motivo): Egreso {
            $equivocado = $this->anular->bloquear($egreso);

            // La misma confirmación otra vez (doble clic, reintento).
            if ($equivocado->reemplazo?->clave_idempotencia === $datos['clave']) {
                return $equivocado->reemplazo;
            }

            $cuenta = $this->anular->cuentaSinPagos($equivocado);
            $corregido = $this->registrar->ejecutar($actor, $datos, $equivocado);

            // La clave ya era de otro egreso: RegistrarEgreso lo devolvió sin registrar nada.
            if ($corregido->corrige_egreso_id !== $equivocado->id) {
                throw ValidationException::withMessages(['motivo' => __('El egreso no tiene una clave válida. Recarga la página.')]);
            }

            // El turno elegido es de la sucursal del corregido; si cambió, el equivocado usa el de la suya.
            $this->anular->revertir($actor, $equivocado, $cuenta, $motivo, [
                'externo' => (bool) ($datos['externo'] ?? false),
                'turno_id' => $corregido->sucursal_id === $equivocado->sucursal_id ? ($datos['turno_id'] ?? null) : null,
            ], $corregido);

            return $corregido;
        }, attempts: 3);
    }
}
