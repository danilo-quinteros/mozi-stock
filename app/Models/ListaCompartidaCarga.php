<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cada vez que una empresa carga una lista compartida en su pedido o compra (aviso «Ya cargaste esta lista» y
 * auditoría). Se consulta siempre filtrando por empresa_id.
 *
 * @property int $id
 * @property int $lista_id
 * @property int $empresa_id
 * @property int|null $user_id
 * @property string $pantalla
 * @property Carbon|null $created_at
 */
class ListaCompartidaCarga extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lista_compartida_cargas';

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
