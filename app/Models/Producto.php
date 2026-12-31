<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEmpresa;
use App\Support\CollationConexion;
use App\Support\Decimal;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ficha única compartida por todas las sucursales. Nunca guarda stock global:
 * las existencias viven en stock_niveles por sucursal.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int|null $categoria_id
 * @property int $unidad_medida_id
 * @property string $tipo_venta
 * @property string|null $sku
 * @property string|null $codigo_barras
 * @property string $nombre
 * @property string|null $contenido
 * @property string|null $marca opcional; en farmacias «Marca / laboratorio». Va en el ticket y la factura: «Paracetamol 500 mg (Bayer)»
 * @property string|null $descripcion
 * @property string $precio_consumidor
 * @property string|null $precio_minorista
 * @property string|null $precio_mayorista
 * @property string $stock_minimo
 * @property string|null $imagen_path
 * @property bool $activo
 * @property bool $controla_stock false: se vende sin mover stock (ESPECIFICACION_PRODUCTOS_SIN_STOCK.md)
 * @property bool $controla_vencimiento stock por lote (ESPECIFICACION_LOTES_Y_VENCIMIENTOS.md); exige controla_stock
 * @property int|null $modelo_id variante de un modelo (ESPECIFICACION_TALLAS_Y_COLORES.md § 6.3); NULL = producto suelto
 * @property int|null $talla_id
 * @property int|null $color_id
 * @property bool $precio_propio false: usa el precio del modelo; true: el cambio de precio del modelo no la toca
 * @property-read string|null $clave_variante columna generada «modelo-talla-color», única por empresa
 * @property string $clase 'venta' o 'materia_prima' (ESPECIFICACION_PRODUCCION.md § 4): la materia prima nunca se vende
 * @property bool $es_servicio servicio (ESPECIFICACION_SERVICIOS.md): producto de venta que nunca controla stock; se gestiona en Servicios
 * @property string|null $stock_maximo aviso de sobre stock y sugerencia de compra (materias primas)
 * @property string|null $observacion
 * @property string $costo_promedio costo promedio ponderado (producción § 9), 6 decimales
 * @property bool $sin_costo alguien confirmó que el material es gratis: con costo 0, producción no lo pide
 * @property int|null $granel_id presentación: granel del que sale al envasarse (producción § 7)
 * @property string|null $granel_por_unidad presentación: granel por unidad, en la unidad del granel
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $nombre_base
 * @property-read string $nombre_completo
 * @property-read string|null $stock Solo en ListadoProductos: stock de la sucursal consultada.
 * @property-read string|null $minimo Solo en ListadoProductos: mínimo efectivo en esa sucursal.
 * @property-read string|null $sin_lote Solo en ListadoProductos: saldo «Sin lote» bajo cero en esa sucursal; null si no falta nada.
 * @property-read Categoria|null $categoria
 * @property-read UnidadMedida $unidad
 * @property-read Modelo|null $modelo
 * @property-read Talla|null $talla
 * @property-read Color|null $color
 */
#[Fillable(['sku', 'codigo_barras', 'nombre', 'marca', 'contenido', 'tipo_venta', 'descripcion'])]
class Producto extends Model
{
    use BelongsToEmpresa;

    /** @use HasFactory<ProductoFactory> */
    use HasFactory;

    protected $table = 'productos';

    /** Producto que se vende (todos los productos anteriores a producción). */
    public const CLASE_VENTA = 'venta';

    /** Materia prima, insumo o envase: solo se usa en producción y nunca se vende (producción PR1). */
    public const CLASE_MATERIA_PRIMA = 'materia_prima';

    /**
     * @var array<int, string>
     */
    private static array $abreviaturasCache = [];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'stock_minimo' => '0.000',
        'tipo_venta' => 'unidad',
        'activo' => true,
        'controla_stock' => true,
        'controla_vencimiento' => false,
        'precio_propio' => false,
        'clase' => self::CLASE_VENTA,
        'es_servicio' => false,
        'costo_promedio' => '0.000000',
        'sin_costo' => false,
    ];

    protected function casts(): array
    {
        return [
            'precio_consumidor' => 'decimal:2',
            'precio_minorista' => 'decimal:2',
            'precio_mayorista' => 'decimal:2',
            'stock_minimo' => 'decimal:3',
            'stock_maximo' => 'decimal:3',
            'costo_promedio' => 'decimal:6',
            'granel_por_unidad' => 'decimal:3',
            'contenido' => 'decimal:3',
            'tipo_venta' => 'string',
            'activo' => 'boolean',
            'controla_stock' => 'boolean',
            'controla_vencimiento' => 'boolean',
            'precio_propio' => 'boolean',
            'es_servicio' => 'boolean',
            'sin_costo' => 'boolean',
        ];
    }

    /**
     * Nombre comercial completo automático ("Desengrasante 350 g") cuando tiene contenido.
     *
     * @return Attribute<string, string>
     */
    protected function nombre(): Attribute
    {
        return Attribute::make(
            get: function (?string $value, array $attributes) {
                $base = (string) ($attributes['nombre'] ?? $value ?? '');
                $contenido = $attributes['contenido'] ?? null;

                if ($contenido === null || $contenido === '') {
                    return $base;
                }

                $unidadId = isset($attributes['unidad_medida_id']) ? (int) $attributes['unidad_medida_id'] : 0;
                $abrev = $this->relationLoaded('unidad')
                    ? $this->unidad->abreviatura
                    : self::abreviaturaUnidad($unidadId);

                return self::formatoNombreCompleto($base, $contenido, $abrev);
            },
            set: fn ($value) => trim((string) $value),
        );
    }

    /**
     * Nombre base sin contenido ni unidad (el campo editable en el formulario).
     *
     * @return Attribute<string, never>
     */
    protected function nombreBase(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => (string) ($attributes['nombre'] ?? ''),
        );
    }

    /**
     * Alias explícito del nombre comercial completo.
     *
     * @return Attribute<string, never>
     */
    protected function nombreCompleto(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->nombre,
        );
    }

    public static function abreviaturaUnidad(int $unidadId): string
    {
        if ($unidadId <= 0) {
            return '';
        }

        if (! array_key_exists($unidadId, self::$abreviaturasCache)) {
            self::$abreviaturasCache[$unidadId] = (string) (DB::table('unidades_medida')
                ->where('id', $unidadId)
                ->value('abreviatura') ?? '');
        }

        return self::$abreviaturasCache[$unidadId];
    }

    public static function limpiarCacheAbreviaturas(): void
    {
        self::$abreviaturasCache = [];
    }

    public static function formatoNombreCompleto(string $nombre, string|int|float|null $contenido = null, ?string $unidadAbreviatura = null): string
    {
        $nombreLimpio = trim($nombre);

        if ($contenido === null || $contenido === '') {
            return $nombreLimpio;
        }

        $cant = Decimal::simple((string) $contenido);
        if ($cant === '' || Decimal::comparar($cant, '0') <= 0) {
            return $nombreLimpio;
        }

        $abrev = trim((string) $unidadAbreviatura);

        return trim($nombreLimpio.' '.$cant.($abrev !== '' ? ' '.$abrev : ''));
    }

    /**
     * El nombre comercial completo en SQL («Desengrasante de cocina 650 ml»), igual que el accessor `nombre` y
     * formatoNombreCompleto(): con contenido mayor que 0 agrega la cantidad sin ceros sobrantes y la abreviatura de la
     * unidad. Para listados con DB::table, que no pasan por el modelo. $p es el alias de productos y $um el de
     * unidades_medida (si la unidad falta, queda solo la cantidad).
     *
     * @param  literal-string  $p
     * @param  literal-string  $um
     * @return literal-string
     */
    public static function sqlNombreCompleto(string $p = 'p', string $um = 'um'): string
    {
        return "CASE WHEN {$p}.contenido IS NOT NULL AND {$p}.contenido > 0 THEN CONCAT_WS(' ', {$p}.nombre, "
            ."TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM {$p}.contenido)), NULLIF({$um}.abreviatura, '')) ELSE {$p}.nombre END";
    }

    /** Cómo se cuenta el stock de un envase: por unidades («5 und.» de «Ambientador 100 ml»). */
    public const ABREVIATURA_ENVASE = 'und.';

    /**
     * Unidad en que se cuentan las existencias. Un envase con contenido se vende por unidades: la unidad del producto
     * es la de su contenido (100 ml), no la del stock (5 frascos son «5 und.», no «5 ml»). Sin contenido, la del
     * producto (kg, L, u, paq.). Misma condición de contenido que el nombre completo.
     */
    public static function abreviaturaStock(string|int|float|null $contenido, string $abreviatura): string
    {
        return $contenido !== null && $contenido !== '' && Decimal::comparar((string) $contenido, '0') > 0
            ? self::ABREVIATURA_ENVASE
            : $abreviatura;
    }

    /** abreviaturaStock() del producto (con la unidad ya cargada). */
    public function unidadStock(): string
    {
        return self::abreviaturaStock($this->contenido, (string) ($this->unidad?->abreviatura ?? ''));
    }

    /**
     * abreviaturaStock() en SQL, para listados con DB::table. $p es el alias de productos y $um el de unidades_medida.
     *
     * @param  literal-string  $p
     * @param  literal-string  $um
     * @return literal-string
     */
    public static function sqlAbreviaturaStock(string $p = 'p', string $um = 'um'): string
    {
        return "CASE WHEN {$p}.contenido IS NOT NULL AND {$p}.contenido > 0 THEN '".self::ABREVIATURA_ENVASE."' ELSE {$um}.abreviatura END";
    }

    public const MAX_MARCA = 60;

    /**
     * Condición de búsqueda de productos por texto, la misma en buscadores, POS y listado: nombre, marca, SKU, código de
     * barras exacto, contenido o el nombre completo con la marca («Paracetamol 500 mg Bayer»). $p es el alias de la
     * tabla productos y $um el de unidades_medida, que la consulta debe tener unida.
     *
     * Los CONCAT_WS llevan la collation de la conexión explícita (CollationConexion): en producción la mezcla de
     * columnas quedaba como utf8mb4_bin sin collation y el LIKE fallaba con «Illegal mix of collations».
     *
     * @template TBuilder of \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder
     *
     * @param  TBuilder  $consulta
     * @return TBuilder
     */
    public static function filtrarPorTexto($consulta, string $termino, string $p = 'productos', string $um = 'um')
    {
        $patron = '%'.addcslashes($termino, '\\%_').'%';
        $collate = CollationConexion::sufijo($consulta->getConnection()->getName());

        return $consulta->where(fn ($q) => $q->where("{$p}.nombre", 'like', $patron)
            ->orWhere("{$p}.marca", 'like', $patron)
            ->orWhere("{$p}.sku", 'like', $patron)
            ->orWhere("{$p}.codigo_barras", $termino)
            ->orWhere("{$p}.contenido", 'like', $patron)
            ->orWhereRaw("(CONCAT_WS(' ', {$p}.nombre, CAST({$p}.contenido AS CHAR), {$um}.abreviatura){$collate}) LIKE ?", [$patron])
            ->orWhereRaw("(CONCAT_WS(' ', {$p}.nombre, {$p}.marca){$collate}) LIKE ?", [$patron]));
    }

    /** Marca escrita por el usuario: sin espacios sobrantes; vacía = sin marca. */
    public static function normalizarMarca(?string $marca): ?string
    {
        $limpia = trim((string) preg_replace('/\s+/u', ' ', (string) $marca));

        return $limpia === '' ? null : $limpia;
    }

    /**
     * Descripción para el ticket y la factura: «Paracetamol 500 mg (Bayer)». Así dos marcas del mismo producto no se
     * ven iguales con precios distintos. Se recorta a $max caracteres (venta_items.descripcion admite 150).
     */
    public static function descripcionConMarca(string $nombre, ?string $marca, int $max = 150): string
    {
        $marca = self::normalizarMarca($marca);
        $texto = $marca === null ? trim($nombre) : trim($nombre).' ('.$marca.')';

        return mb_strlen($texto) > $max ? rtrim(mb_substr($texto, 0, $max)) : $texto;
    }

    /**
     * Cómo se vende, deducido sin preguntarlo: con contenido es un envase y se vende por unidades («Aceite 1 L»); sin
     * contenido, una unidad que admite decimales (kg, L, m) se vende por peso o medida y las demás por unidades. Es la
     * regla de la ficha del producto y de la importación. `tipo_venta = unidad` obliga a cantidades enteras.
     */
    public static function tipoVentaPara(?string $contenido, bool $admiteDecimales): string
    {
        return ($contenido === null || trim($contenido) === '') && $admiteDecimales ? 'medida' : 'unidad';
    }

    /**
     * A granel, en SQL: se vende por peso o medida, sin envase. No es un dato que se marque: se deduce de la ficha, como
     * en tipoVentaPara(): sin contenido, y con una unidad de peso o volumen (las que admiten decimales —kg, L, m—, o g, mg
     * y ml). Una presentación que se obtiene envasando un granel y los servicios no lo son. $p y $um: ver sqlNombreCompleto().
     *
     * @param  literal-string  $p
     * @param  literal-string  $um
     * @return literal-string
     */
    public static function sqlAGranel(string $p = 'p', string $um = 'um'): string
    {
        return "({$p}.es_servicio = 0 AND {$p}.granel_id IS NULL AND ({$p}.contenido IS NULL OR {$p}.contenido <= 0) "
            ."AND ({$um}.admite_decimales = 1 OR {$um}.abreviatura IN ('g', 'mg', 'ml')))";
    }

    /**
     * Envasado, en SQL: su ficha dice cuánto trae («Suavizante 1 L») o se obtiene envasando un granel. Lo que se vende por
     * pieza sin contenido (una escoba) no es a granel ni envasado.
     *
     * @param  literal-string  $p
     * @return literal-string
     */
    public static function sqlEnvasado(string $p = 'p'): string
    {
        return "({$p}.es_servicio = 0 AND ({$p}.contenido > 0 OR {$p}.granel_id IS NOT NULL))";
    }

    public function esPorUnidad(): bool
    {
        return ($this->tipo_venta ?? 'unidad') === 'unidad';
    }

    public function esPorMedida(): bool
    {
        return ($this->tipo_venta ?? 'unidad') === 'medida';
    }

    /**
     * @return BelongsTo<Categoria, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * @return BelongsTo<UnidadMedida, $this>
     */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }

    /** Combinación de talla y color de un modelo (tallas y colores § 2). */
    public function esVariante(): bool
    {
        return $this->modelo_id !== null;
    }

    /**
     * Si hay foto que mostrar (tallas y colores § 4.5): la propia o, en una variante sin foto, la del modelo. Para no
     * consultar fila por fila, la del modelo solo cuenta si la relación `modelo` ya está cargada (las pantallas la
     * cargan solo con la capacidad activa). La sirve ProductoImagenController, que aplica el mismo respaldo.
     */
    public function tieneFoto(): bool
    {
        if ($this->imagen_path !== null) {
            return true;
        }

        return $this->modelo_id !== null && $this->relationLoaded('modelo') && $this->modelo?->imagen_path !== null;
    }

    /**
     * Versión vigente de la receta del producto fabricado (producción § 5); null si no tiene.
     *
     * @return HasOne<Receta, $this>
     */
    public function recetaVigente(): HasOne
    {
        return $this->hasOne(Receta::class)->where('vigente', true);
    }

    /**
     * @return BelongsTo<Modelo, $this>
     */
    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    /**
     * @return BelongsTo<Talla, $this>
     */
    public function talla(): BelongsTo
    {
        return $this->belongsTo(Talla::class);
    }

    /**
     * @return BelongsTo<Color, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class);
    }

    /**
     * @return HasMany<StockNivel, $this>
     */
    public function stock(): HasMany
    {
        return $this->hasMany(StockNivel::class);
    }

    /**
     * Presentación: granel del que sale (ESPECIFICACION_PRODUCCION.md § 7.1).
     *
     * @return BelongsTo<Producto, $this>
     */
    public function granel(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'granel_id');
    }

    /**
     * Presentación: envases por unidad, en su orden.
     *
     * @return HasMany<PresentacionEnvase, $this>
     */
    public function envases(): HasMany
    {
        return $this->hasMany(PresentacionEnvase::class, 'presentacion_id')->orderBy('orden');
    }

    /**
     * @return HasOne<ProductoVinculoExterno, $this>
     */
    public function vinculoExterno(): HasOne
    {
        return $this->hasOne(ProductoVinculoExterno::class, 'producto_id');
    }
}
