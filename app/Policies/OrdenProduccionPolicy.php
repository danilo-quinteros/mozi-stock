<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\OrdenProduccion;
use App\Models\User;

/**
 * Órdenes de producción: permiso produccion.gestionar, dentro de su alcance de sucursales (ESPECIFICACION_PERMISOS.md
 * § 6.2). Quien trabaja en una sola sucursal solo ve, edita, aprueba, finaliza y anula las de la suya. El estado que
 * exige cada operación lo valida su acción.
 */
class OrdenProduccionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tienePermiso(Permiso::ProduccionGestionar);
    }

    public function view(User $user, OrdenProduccion $orden): bool
    {
        return $this->viewAny($user) && $user->empresa_id === $orden->empresa_id && $user->alcanzaSucursal($orden->sucursal_id);
    }

    public function update(User $user, OrdenProduccion $orden): bool
    {
        return $this->view($user, $orden);
    }
}
