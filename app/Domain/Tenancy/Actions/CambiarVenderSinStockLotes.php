<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Casilla «También los productos con lote y vencimiento» de Configuración → Ventas sin stock (decisión del propietario,
 * 31/12/2026). Va aparte y apagada: con ella no se sabe de qué lote salió lo vendido, y una farmacia puede necesitarlo.
 * Depende de «Permitir vender sin stock registrado»: no se enciende sin él, y al apagarlo CambiarVenderSinStock la apaga.
 */
final class CambiarVenderSinStockLotes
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

            if ($bloqueada->vender_sin_stock_lotes === $permitir) {
                return false;
            }

            if ($permitir && ! $bloqueada->vender_sin_stock) {
                throw ValidationException::withMessages(['vender_sin_stock_lotes' => __('Primero activa «Permitir vender sin stock registrado».')]);
            }

            $bloqueada->vender_sin_stock_lotes = $permitir;
            $bloqueada->save();
            $this->auditor->registrar('empresa.vender_sin_stock_lotes', $bloqueada, $actor, $bloqueada->id,
                ['vender_sin_stock_lotes' => ! $permitir], ['vender_sin_stock_lotes' => $permitir]);

            return true;
        });
    }
}
