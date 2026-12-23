<?php

namespace App\Domain\Caja\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrige el fondo inicial de un turno abierto (decisión del propietario, 23/12/2026). Solo quien supervisa cajas
 * (administrador o encargado) y en una sucursal de su alcance; queda en auditoría quién lo cambió, cuándo y los dos
 * importes. Un turno cerrado no se toca: su efectivo esperado y su diferencia ya quedaron guardados.
 */
final class CorregirFondoInicial
{
    public const ACCION = 'turno_caja.fondo_modificado';

    public function __construct(private readonly Auditor $auditor) {}

    public function ejecutar(User $actor, TurnoCaja $turno, string $montoApertura): TurnoCaja
    {
        $monto = Decimal::normalizar($montoApertura, Decimal::ESCALA_DINERO);

        if ($monto === null || Decimal::comparar($monto, '0', Decimal::ESCALA_DINERO) < 0) {
            throw ValidationException::withMessages([
                'monto_apertura' => __('El fondo inicial debe ser un número válido mayor o igual a cero.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $turno, $monto): TurnoCaja {
            // Mismo bloqueo que el cierre y los movimientos: el fondo no cambia mientras se calcula un arqueo.
            /** @var TurnoCaja $bloqueado */
            $bloqueado = TurnoCaja::withoutGlobalScopes()
                ->where('empresa_id', $actor->empresa_id)
                ->whereKey($turno->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $bloqueado->estaAbierto()) {
                throw ValidationException::withMessages([
                    'turno' => __('Este turno ya está cerrado: su fondo inicial no se puede modificar.'),
                ]);
            }

            if (! $bloqueado->usuarioPuedeCorregirFondo($actor)) {
                throw ValidationException::withMessages([
                    'turno' => __('Solo el administrador o el encargado pueden modificar el fondo inicial.'),
                ]);
            }

            $anterior = (string) $bloqueado->monto_apertura;

            // Repetir la solicitud (doble clic) no deja un segundo registro.
            if (Decimal::comparar($anterior, $monto, Decimal::ESCALA_DINERO) === 0) {
                return $bloqueado;
            }

            $bloqueado->monto_apertura = $monto;
            $bloqueado->save();

            $this->auditor->registrar(self::ACCION, $bloqueado, $actor, $bloqueado->empresa_id,
                ['monto_apertura' => $anterior], ['monto_apertura' => $monto]);

            return $bloqueado;
        });
    }
}
