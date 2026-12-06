<?php

namespace App\Domain\ListasCompartidas\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\EmpresaProveedorExterno;
use App\Models\ProveedorExterno;
use App\Models\ProveedorExternoEmpresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Marca o desmarca la empresa de MoziStock que es el proveedor externo (Cyclone), § 4.1.
 * Marcar cambia el driver a «mozistock»: el catálogo de las distribuidoras sale de los productos de esa empresa.
 * Desmarcar vuelve a la API («cyclone»). Ninguna de las dos borra productos ni enlaces de las distribuidoras.
 */
final class MarcarEmpresaProveedora
{
    public const DRIVER_MOZISTOCK = 'mozistock';

    public const DRIVER_API = 'cyclone';

    public function __construct(private readonly Auditor $auditor) {}

    public function marcar(User $actor, Empresa $empresa, ProveedorExterno $proveedor): ProveedorExternoEmpresa
    {
        Gate::forUser($actor)->authorize('marcarComoProveedora', $empresa);

        return DB::transaction(function () use ($actor, $empresa, $proveedor): ProveedorExternoEmpresa {
            // El proveedor bloqueado serializa dos marcas simultáneas (doble clic o dos superadmins).
            $proveedor = ProveedorExterno::query()->whereKey($proveedor->id)->lockForUpdate()->firstOrFail();
            $empresa = Empresa::query()->whereKey($empresa->id)->lockForUpdate()->firstOrFail();

            $actual = ProveedorExternoEmpresa::query()->where('proveedor_externo_id', $proveedor->id)->first();
            if ($actual !== null) {
                if ($actual->empresa_id === $empresa->id) {
                    return $actual;
                }

                throw ValidationException::withMessages(['empresa' => __('Ya hay otra empresa marcada como :proveedor. Desmárcala primero.', ['proveedor' => $proveedor->nombre])]);
            }

            if (! $empresa->activa) {
                throw ValidationException::withMessages(['empresa' => __('La empresa debe estar activa.')]);
            }

            $esDistribuidora = EmpresaProveedorExterno::withoutGlobalScopes()
                ->where('empresa_id', $empresa->id)
                ->where('proveedor_externo_id', $proveedor->id)
                ->where('activo', true)
                ->exists();
            if ($esDistribuidora) {
                throw ValidationException::withMessages(['empresa' => __('Esta empresa es distribuidora de :proveedor. Desvincúlala antes de marcarla.', ['proveedor' => $proveedor->nombre])]);
            }

            if (ProveedorExternoEmpresa::query()->where('empresa_id', $empresa->id)->exists()) {
                throw ValidationException::withMessages(['empresa' => __('Esta empresa ya está marcada como otro proveedor.')]);
            }

            $marca = new ProveedorExternoEmpresa;
            $marca->proveedor_externo_id = $proveedor->id;
            $marca->empresa_id = $empresa->id;
            $marca->marcado_por = $actor->id;
            $marca->save();

            $driverAnterior = $proveedor->driver;
            $proveedor->driver = self::DRIVER_MOZISTOCK;
            $proveedor->save();

            $this->auditor->registrar('proveedor_externo.empresa_marcada', $marca, $actor, $empresa->id,
                ['driver' => $driverAnterior], ['driver' => self::DRIVER_MOZISTOCK, 'proveedor' => $proveedor->codigo]);

            return $marca;
        });
    }

    public function desmarcar(User $actor, ProveedorExterno $proveedor): void
    {
        DB::transaction(function () use ($actor, $proveedor): void {
            $proveedor = ProveedorExterno::query()->whereKey($proveedor->id)->lockForUpdate()->firstOrFail();
            $marca = ProveedorExternoEmpresa::query()->where('proveedor_externo_id', $proveedor->id)->first();

            if ($marca === null) {
                return;
            }

            $empresa = Empresa::query()->findOrFail($marca->empresa_id);
            Gate::forUser($actor)->authorize('marcarComoProveedora', $empresa);

            $marca->delete();
            $proveedor->driver = self::DRIVER_API;
            $proveedor->save();

            $this->auditor->registrar('proveedor_externo.empresa_desmarcada', $marca, $actor, $empresa->id,
                ['driver' => self::DRIVER_MOZISTOCK], ['driver' => self::DRIVER_API, 'proveedor' => $proveedor->codigo]);
        });
    }
}
