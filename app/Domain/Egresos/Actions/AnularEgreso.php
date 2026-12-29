<?php

namespace App\Domain\Egresos\Actions;

use App\Domain\Auditoria\Auditor;
use App\Domain\Caja\CajaOperacion;
use App\Domain\Caja\LibroCaja;
use App\Models\CuentaPagar;
use App\Models\Egreso;
use App\Models\PagoCuentaPagar;
use App\Models\User;
use App\Support\Decimal;
use App\Support\MotivoAnulacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Anulación de un egreso (decisión del propietario, 29/12/2026; permiso egresos.corregir). Nada se borra. En una
 * transacción:
 *
 * - devuelve lo pagado al registrarlo, por medio y con la fecha y hora actuales (origen «anulacion_egreso»). El día del
 *   egreso y los arqueos cerrados no cambian;
 * - anula su cuenta por pagar. Si tiene pagos vigentes, primero hay que anularlos.
 *
 * Anular dos veces no hace nada. Orden de bloqueo: egreso → cuenta por pagar → turno.
 */
final class AnularEgreso
{
    public const ORIGEN_CAJA = 'anulacion_egreso';

    public function __construct(
        private readonly CajaOperacion $cajas,
        private readonly LibroCaja $caja,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array{motivo: string|null, externo?: bool, turno_id?: int|null}  $datos
     */
    public function ejecutar(User $actor, Egreso $egreso, array $datos): Egreso
    {
        Gate::forUser($actor)->authorize('anular', $egreso);
        $motivo = MotivoAnulacion::validar($datos['motivo'] ?? null);

        return DB::transaction(function () use ($actor, $egreso, $datos, $motivo): Egreso {
            $bloqueado = $this->bloquear($egreso);

            return $bloqueado->estaAnulado() ? $bloqueado
                : $this->revertir($actor, $bloqueado, $this->cuentaSinPagos($bloqueado), $motivo, $datos);
        }, attempts: 3);
    }

    /** El egreso bloqueado hasta el final de la transacción. */
    public function bloquear(Egreso $egreso): Egreso
    {
        return Egreso::query()->whereKey($egreso->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Su cuenta por pagar bloqueada (null si se pagó entero). Con pagos vigentes no se sigue: ese dinero ya salió y se
     * devuelve anulando cada pago, en su propia pantalla.
     */
    public function cuentaSinPagos(Egreso $egreso): ?CuentaPagar
    {
        $cuenta = CuentaPagar::query()->where('egreso_id', $egreso->id)->lockForUpdate()->first();
        $egreso->setRelation('cuentaPagar', $cuenta);

        if (($impedimento = self::impedimento($egreso)) !== null) {
            throw ValidationException::withMessages(['motivo' => $impedimento]);
        }

        return $cuenta;
    }

    /** Por qué un egreso no se puede corregir ni anular, o null si se puede. */
    public static function impedimento(Egreso $egreso): ?string
    {
        if ($egreso->estaAnulado()) {
            return $egreso->reemplazo === null
                ? (string) __('El egreso :codigo ya está anulado.', ['codigo' => $egreso->codigo()])
                : (string) __('El egreso :codigo ya se corrigió: lo reemplaza :reemplazo.', ['codigo' => $egreso->codigo(), 'reemplazo' => $egreso->reemplazo->codigo()]);
        }

        return $egreso->cuentaPagar !== null && PagoCuentaPagar::query()->where('cuenta_pagar_id', $egreso->cuentaPagar->id)->whereNull('anulado_at')->exists()
            ? (string) __('Su deuda :cuenta ya tiene pagos. Anúlalos primero en Cuentas por pagar y vuelve a intentarlo.', ['cuenta' => $egreso->cuentaPagar->codigo()])
            : null;
    }

    /**
     * Parte común de anular y corregir: dinero, deuda y marca de anulado. Dentro de la transacción del llamador, con el
     * egreso y su cuenta bloqueados.
     *
     * @param  array{externo?: bool, turno_id?: int|null}  $datos  caja a la que vuelve el efectivo
     * @param  Egreso|null  $reemplazo  el egreso corregido, ya registrado
     */
    public function revertir(User $actor, Egreso $egreso, ?CuentaPagar $cuenta, string $motivo, array $datos, ?Egreso $reemplazo = null): Egreso
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Un egreso solo se revierte dentro de una transacción.');
        }

        $ahora = Carbon::now();

        if (Decimal::comparar($egreso->pagado, '0', Decimal::ESCALA_DINERO) > 0) {
            $caja = $this->cajas->resolver($actor, $egreso->sucursal_id, $egreso->monto_efectivo, (bool) ($datos['externo'] ?? false),
                'externo', isset($datos['turno_id']) ? (int) $datos['turno_id'] : null);
            $this->caja->registrar($actor, $egreso->sucursal_id, 'ingreso',
                ['efectivo' => $egreso->monto_efectivo, 'electronico' => $egreso->monto_electronico], self::ORIGEN_CAJA, $egreso->id, $ahora,
                $caja['caja_id'], $caja['turno_id']);
        }

        if ($cuenta !== null && ! $cuenta->estaAnulado()) {
            $cuenta->anulado_at = $ahora;
            $cuenta->anulado_por = $actor->id;
            $cuenta->motivo_anulacion = $motivo;
            $cuenta->save();

            $this->auditor->registrar('cuenta_pagar.anulada', $cuenta, $actor, $cuenta->empresa_id, despues: [
                'cuenta' => $cuenta->codigo(), 'importe' => $cuenta->importe(), 'saldo_pendiente' => $cuenta->saldo_pendiente,
                'motivo' => $egreso->codigo().' · '.$motivo,
            ]);
        }

        $egreso->anulado_at = $ahora;
        $egreso->anulado_por = $actor->id;
        $egreso->motivo_anulacion = $motivo;
        $egreso->save();

        $this->auditor->registrar($reemplazo === null ? 'egreso.anulado' : 'egreso.corregido', $egreso, $actor, $egreso->empresa_id, despues: [
            'egreso' => $egreso->codigo(), 'motivo' => $motivo, 'monto' => $egreso->monto, 'pagado' => $egreso->pagado,
            'cuenta_pagar' => $cuenta?->codigo(), 'externo' => $caja['externo'] ?? null, 'turno_caja_id' => $caja['turno_id'] ?? null,
        ] + ($reemplazo === null ? [] : ['reemplazo' => $reemplazo->codigo()]));

        return $egreso;
    }
}
