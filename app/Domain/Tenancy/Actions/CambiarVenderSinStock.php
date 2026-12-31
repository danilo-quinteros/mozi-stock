<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Interruptor «Permitir vender sin stock registrado» de Configuración: el administrador de la empresa o el
 * superadministrador. Encendido, todos los usuarios de la empresa tienen el permiso «Vender sin stock», también los que
 * se creen después (PermisosUsuario). Apagado (por defecto), nadie vende sin stock.
 * Apagarlo no cambia los saldos que ya quedaron negativos: se regularizan con compras, traspasos o ajustes. Sí apaga la
 * casilla de los productos con lote (CambiarVenderSinStockLotes), para que volver a encenderlo no la active sin querer.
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

            $apagaLotes = ! $permitir && $bloqueada->vender_sin_stock_lotes;
            $bloqueada->vender_sin_stock = $permitir;
            $bloqueada->vender_sin_stock_lotes = $bloqueada->vender_sin_stock_lotes && $permitir;
            $bloqueada->save();
            $this->auditor->registrar('empresa.vender_sin_stock', $bloqueada, $actor, $bloqueada->id,
                ['vender_sin_stock' => ! $permitir] + ($apagaLotes ? ['vender_sin_stock_lotes' => true] : []),
                ['vender_sin_stock' => $permitir] + ($apagaLotes ? ['vender_sin_stock_lotes' => false] : []));

            return true;
        });
    }
}
