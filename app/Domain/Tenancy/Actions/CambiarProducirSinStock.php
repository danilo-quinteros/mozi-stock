<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Interruptor «Permitir producir sin stock registrado» de Configuración, aparte del de ventas. Apagado (por defecto),
 * una orden o un envasado sin material suficiente se rechaza como siempre. Apagarlo no cambia los saldos que ya
 * quedaron negativos: se regularizan con compras, traspasos o ajustes.
 */
final class CambiarProducirSinStock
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

            if ($bloqueada->producir_sin_stock === $permitir) {
                return false;
            }

            $bloqueada->producir_sin_stock = $permitir;
            $bloqueada->save();
            $this->auditor->registrar('empresa.producir_sin_stock', $bloqueada, $actor, $bloqueada->id,
                ['producir_sin_stock' => ! $permitir], ['producir_sin_stock' => $permitir]);

            return true;
        });
    }
}
