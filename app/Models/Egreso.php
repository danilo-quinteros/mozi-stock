<?php

namespace App\Models;

use App\Models\Concerns\Anulable;
use App\Models\Concerns\BelongsToEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Gasto operativo (sueldos, alquiler, servicios...) reconocido por su monto total. Lo pagado
 * al registrarlo sale de caja una sola vez; si queda saldo (parcial o pendiente), la deuda vive
 * en CuentaPagar. Las compras de stock nunca se registran como egreso.
 *
 * Inmutable: quien tiene egresos.corregir puede anularlo, una sola vez (AnularEgreso), o corregirlo, que es anularlo y
 * registrar el que lo reemplaza (CorregirEgreso). Los anulados no suman en listados ni reportes de gastos.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $numero
 * @property int $sucursal_id
 * @property int|null $caja_id
 * @property int|null $turno_caja_id
 * @property int $categoria_egreso_id
 * @property int|null $proveedor_id
 * @property int $usuario_id
 * @property string $descripcion
 * @property string|null $metodo
 * @property string $monto
 * @property string $condicion
 * @property string $pagado
 * @property string $monto_efectivo
 * @property string $monto_electronico
 * @property Carbon|null $vencimiento
 * @property bool $pago_externo
 * @property Carbon $fecha
 * @property string $clave_idempotencia
 * @property Carbon|null $anulado_at
 * @property int|null $anulado_por
 * @property string|null $motivo_anulacion
 * @property int|null $corrige_egreso_id el egreso anulado que este reemplaza
 * @property Carbon $created_at
 * @property-read Sucursal $sucursal
 * @property-read CategoriaEgreso $categoria
 * @property-read User $usuario
 * @property-read Proveedor|null $proveedor
 * @property-read CuentaPagar|null $cuentaPagar
 * @property-read User|null $anuladoPor
 * @property-read Egreso|null $corrige
 * @property-read Egreso|null $reemplazo
 */
class Egreso extends Model
{
    use Anulable, BelongsToEmpresa;

    public const UPDATED_AT = null;

    protected $table = 'egresos';

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'pagado' => 'decimal:2',
            'monto_efectivo' => 'decimal:2',
            'monto_electronico' => 'decimal:2',
            'vencimiento' => 'date',
            'pago_externo' => 'boolean',
            'fecha' => 'datetime',
            'anulado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Egreso $egreso): void {
            if (! $egreso->soloSeAnula()) {
                throw new LogicException('Un egreso registrado no se modifica: solo se anula, una vez.');
            }
        });
        static::deleting(fn () => throw new LogicException('Un egreso registrado no se elimina.'));
    }

    public function codigo(): string
    {
        return 'EGR-'.str_pad((string) $this->numero, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @return BelongsTo<CategoriaEgreso, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaEgreso::class, 'categoria_egreso_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Proveedor del gasto (de Contactos › Proveedores); obligatorio cuando queda deuda.
     *
     * @return BelongsTo<Proveedor, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /**
     * @return HasOne<CuentaPagar, $this>
     */
    public function cuentaPagar(): HasOne
    {
        return $this->hasOne(CuentaPagar::class);
    }

    /**
     * El egreso equivocado que este reemplazó.
     *
     * @return BelongsTo<Egreso, $this>
     */
    public function corrige(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrige_egreso_id');
    }

    /**
     * El egreso corregido que reemplazó a este.
     *
     * @return HasOne<Egreso, $this>
     */
    public function reemplazo(): HasOne
    {
        return $this->hasOne(self::class, 'corrige_egreso_id');
    }
}
