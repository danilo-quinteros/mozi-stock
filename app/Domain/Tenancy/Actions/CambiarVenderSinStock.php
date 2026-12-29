<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Interruptor «Permitir vender sin stock registrado» de Configuración: el administrador de la empresa o el
 * superadministrador. Apagado (por defecto), nadie vende sin stock aunque su rol tenga el permiso «Vender sin stock».
 * Apagarlo no cambia los saldos que ya quedaron negativos: se regularizan con compras, traspasos o ajustes.
 */
final class CambiarVenderSinStock
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @return bool true si cambió; repetir el mismo valor no hace nada ni deja auditoría
     */
    public function ejecutar(User $actor, Empresa $empresa, bool $permitir): bool
    {
        Gate::forUser($actor)->authorize('cambiarFunciones', $empresa);

        return DB::transaction(function () use ($actor, $empresa, $permitir): bool {
            $bloqueada = Empresa::query()->whereKey($empresa->id)->lockForUpdate()->firstOrFail();

            if ($bloqueada->vender_sin_stock === $permitir) {
                return false;
            }

            $bloqueada->vender_sin_stock = $permitir;
            $bloqueada->save();
            $this->auditor->registrar('empresa.vender_sin_stock', $bloqueada, $actor, $bloqueada->id,
                ['vender_sin_stock' => ! $permitir], ['vender_sin_stock' => $permitir]);

            return true;
        });
    }
}
