<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cliente de Cyclone que corresponde a una distribuidora (§ 5). Lo crean y cambian solo usuarios de Cyclone; se lee
 * siempre filtrando por empresa_id (la empresa Cyclone). No modifica la tabla clientes.
 *
 * @property int $id
 * @property int $empresa_distribuidora_id
 * @property int $empresa_id
 * @property int $cliente_id
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ListaCompartidaCliente extends Model
{
    protected $table = 'lista_compartida_clientes';
}
