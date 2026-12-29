<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Envasado;
use App\Models\User;

/**
 * Envasados: permiso produccion.gestionar, dentro de su alcance de sucursales (ESPECIFICACION_PERMISOS.md § 6.2). No se
 * editan ni se anulan; la sucursal de uno nuevo la resuelve RegistrarEnvasado.
 */
class EnvasadoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tienePermiso(Permiso::ProduccionGestionar);
    }

    public function view(User $user, Envasado $envasado): bool
    {
        return $this->viewAny($user) && $user->empresa_id === $envasado->empresa_id && $user->alcanzaSucursal($envasado->sucursal_id);
    }
}
