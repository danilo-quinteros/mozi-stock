<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pedido entre Cyclone y una distribuidora (ESPECIFICACION_LISTAS_COMPARTIDAS.md V2). Cruza entre empresas por diseño,
 * así que no lleva el scope de empresa: toda lectura pasa por ListasCompartidas\Listas::visible() o filtra por una de
 * las dos empresas. No es una venta ni una compra: no mueve stock ni dinero.
 *
 * @property int $id
 * @property string $codigo
 * @property int $empresa_cyclone_id
 * @property int $empresa_distribuidora_id
 * @property string $iniciada_por
 * @property string $estado
 * @property int $version
 * @property list<array{clave: string, nombre: string, cantidad: string, precio: string|null}> $lineas
 * @property CarbonImmutable $vence_en
 * @property int|null $respondida_por
 * @property CarbonImmutable|null $respondida_en
 * @property string|null $motivo_rechazo
 * @property int|null $pedido_id
 * @property int|null $compra_id
 * @property int|null $creado_por
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Empresa $empresaCyclone
 * @property-read Empresa $empresaDistribuidora
 * @property-read Pedido|null $pedido
 */
class ListaCompartida extends Model
{
    public const INICIA_DISTRIBUIDORA = 'distribuidora';

    public const INICIA_CYCLONE = 'cyclone';

    public const PENDIENTE_CYCLONE = 'pendiente_cyclone';

    public const PENDIENTE_DISTRIBUIDORA = 'pendiente_distribuidora';

    public const ACEPTADA = 'aceptada';

    public const RECHAZADA = 'rechazada';

    public const MAX_LINEAS = 200;

    public const DIAS_VIGENCIA = 30;

    protected $table = 'listas_compartidas';

    protected function casts(): array
    {
        return [
            'lineas' => 'array',
            'version' => 'integer',
            'vence_en' => 'immutable_datetime',
            'respondida_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresaCyclone(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_cyclone_id');
    }

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresaDistribuidora(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_distribuidora_id');
    }

    /**
     * Cotización de Cyclone creada al convertir. Sin el scope de empresa: la distribuidora solo ve su estado
     * (para «Concretada»), nunca la abre.
     *
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id')->withoutGlobalScopes();
    }

    /** Aceptada, con la venta de Cyclone confirmada y la compra de la distribuidora registrada (§ 4). */
    public function concretada(): bool
    {
        return $this->estado === self::ACEPTADA && $this->compra_id !== null
            && $this->pedido !== null && $this->pedido->estado === EstadoPedido::Vendido;
    }

    public function pendiente(): bool
    {
        return in_array($this->estado, [self::PENDIENTE_CYCLONE, self::PENDIENTE_DISTRIBUIDORA], true);
    }

    /** Pendiente y sin cambios durante 30 días. Una lista aceptada o rechazada no vence. */
    public function vencida(): bool
    {
        return $this->pendiente() && $this->vence_en->isPast();
    }

    /**
     * Listas en las que participa la empresa, de cualquiera de los dos lados.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDeEmpresa(Builder $query, int $empresaId): void
    {
        $query->where(fn (Builder $q) => $q->where('empresa_cyclone_id', $empresaId)->orWhere('empresa_distribuidora_id', $empresaId));
    }
}
