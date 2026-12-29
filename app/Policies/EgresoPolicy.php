<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Egreso;
use App\Models\User;

/**
 * Egresos: permiso egresos.gestionar, dentro de su alcance de sucursales. Corregir o anular uno registrado pide además
 * egresos.corregir (29/12/2026).
 */
class EgresoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tienePermiso(Permiso::EgresosGestionar);
    }

    public function view(User $user, Egreso $egreso): bool
    {
        return $this->viewAny($user) && $user->empresa_id === $egreso->empresa_id && $user->alcanzaSucursal($egreso->sucursal_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Vale también para corregirlo: la corrección anula este egreso y registra el que lo reemplaza. */
    public function anular(User $user, Egreso $egreso): bool
    {
        return $user->tienePermiso(Permiso::EgresosCorregir) && $this->view($user, $egreso);
    }
}
