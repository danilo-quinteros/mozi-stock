<?php

namespace App\Domain\CatalogoExterno\Actions;

use App\Domain\Auditoria\Auditor;
use App\Models\Empresa;
use App\Models\EmpresaProveedorExterno;
use App\Models\ProveedorExterno;
use App\Models\ProveedorExternoEmpresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class VincularEmpresaProveedor
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RegistrarProveedorDeCompras $proveedorDeCompras,
    ) {}

    public function ejecutar(User $actor, Empresa $empresa, ProveedorExterno $proveedor, bool $activo): EmpresaProveedorExterno
    {
        Gate::forUser($actor)->authorize('cambiarAcceso', $empresa);

        // La empresa que ES el proveedor (marcada en Superadmin) no puede ser a la vez su distribuidora.
        if ($activo && ProveedorExternoEmpresa::query()->where('empresa_id', $empresa->id)->exists()) {
            throw ValidationException::withMessages(['empresa' => __('Esta empresa está marcada como :proveedor y no puede ser su distribuidora.', ['proveedor' => $proveedor->nombre])]);
        }

        return DB::transaction(function () use ($actor, $empresa, $proveedor, $activo) {
            $vinculo = EmpresaProveedorExterno::withoutGlobalScopes()
                ->where('empresa_id', $empresa->id)
                ->where('proveedor_externo_id', $proveedor->id)
                ->first();

            $antes = $vinculo ? ['activo' => $vinculo->activo] : null;

            if ($vinculo === null) {
                $vinculo = new EmpresaProveedorExterno([
                    'empresa_id' => $empresa->id,
                    'proveedor_externo_id' => $proveedor->id,
                    'activo' => $activo,
                    'vinculado_por' => $actor->id,
                ]);
                $vinculo->empresa_id = $empresa->id;
                $vinculo->save();
            } else {
                $vinculo->activo = $activo;
                $vinculo->save();
            }

            // Al activar, el proveedor externo queda también como proveedor de compras de la empresa.
            $proveedorCompras = $activo ? $this->proveedorDeCompras->ejecutar($empresa, $proveedor) : null;

            $accion = $activo ? 'empresa.proveedor_externo_vinculado' : 'empresa.proveedor_externo_desvinculado';
            $this->auditor->registrar(
                $accion,
                $vinculo,
                $actor,
                $empresa->id,
                $antes,
                ['activo' => $activo, 'proveedor' => $proveedor->codigo] + ($proveedorCompras !== null ? ['proveedor_compras_id' => $proveedorCompras->id] : [])
            );

            return $vinculo;
        });
    }
}
