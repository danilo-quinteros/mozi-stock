<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lista de productos que una empresa comparte con su contraparte (Cyclone ↔ distribuidora) mediante un código.
 * Cruza entre empresas por diseño, así que no lleva el scope de empresa: solo se lee con ResolverLista, que exige
 * que quien carga sea la otra parte.
 *
 * @property int $id
 * @property string $codigo
 * @property int $empresa_origen_id
 * @property int|null $empresa_destino_id
 * @property string $origen_tipo
 * @property int|null $origen_id
 * @property list<array{clave: string, nombre: string, cantidad: string, precio: string|null}> $lineas
 * @property int|null $creado_por
 * @property CarbonImmutable $vence_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Empresa $empresaOrigen
 */
class ListaCompartida extends Model
{
    public const ORIGEN_COMPRA = 'compra';

    public const ORIGEN_PEDIDO = 'pedido';

    public const ORIGEN_VENTA = 'venta';

    public const MAX_LINEAS = 200;

    public const DIAS_VIGENCIA = 30;

    protected $table = 'listas_compartidas';

    protected function casts(): array
    {
        return [
            'lineas' => 'array',
            'vence_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresaOrigen(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_origen_id');
    }

    public function vencida(): bool
    {
        return $this->vence_en->isPast();
    }
}
