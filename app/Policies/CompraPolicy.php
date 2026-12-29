<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Compra;
use App\Models\User;

/**
 * Compras: permiso compras.gestionar, dentro de su alcance de sucursales (ESPECIFICACION_PERMISOS.md § 4.2). Corregir o
 * anular una registrada pide además compras.corregir (29/12/2026).
 */
class CompraPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tienePermiso(Permiso::ComprasGestionar);
    }

    public function view(User $user, Compra $compra): bool
    {
        return $this->viewAny($user) && $user->empresa_id === $compra->empresa_id && $user->alcanzaSucursal($compra->sucursal_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Vale también para corregirla: la corrección anula esta compra y registra la que la reemplaza. */
    public function anular(User $user, Compra $compra): bool
    {
        return $user->tienePermiso(Permiso::ComprasCorregir) && $this->view($user, $compra);
    }
}
