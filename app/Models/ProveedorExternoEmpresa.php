<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Empresa de MoziStock marcada por el superadmin como el proveedor externo (Cyclone). Configuración global del
 * superadmin: no lleva el scope de empresa porque no es un dato de un tenant sino quién es quién entre tenants.
 *
 * @property int $id
 * @property int $proveedor_externo_id
 * @property int $empresa_id
 * @property int|null $marcado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProveedorExterno $proveedor
 * @property-read Empresa $empresa
 */
class ProveedorExternoEmpresa extends Model
{
    protected $table = 'proveedor_externo_empresas';

    /**
     * @return BelongsTo<ProveedorExterno, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(ProveedorExterno::class, 'proveedor_externo_id');
    }

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
