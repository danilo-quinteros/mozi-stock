<?php

namespace App\Domain\Catalogo\Actions;

use App\Domain\Catalogo\Importacion\ValidadorImportacion;
use App\Enums\Capacidad;
use App\Models\ImportacionProducto;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Carga rápida de productos: para el negocio que no tiene su lista en Excel. Cada fila de la pantalla (nombre, precio
 * de venta, stock actual y código de barras opcionales) se guarda como una importación ya asignada y se valida con
 * ValidadorImportacion; al confirmar se usa ConfirmarImportacionProductos. Así la carga rápida tiene las mismas reglas
 * que la ficha y la importación (precios, duplicados por código, stock entero por unidad), crea todo en una sola
 * transacción, una única vez, y el stock entra como «Inventario inicial»: no es una compra, no toca caja ni cuentas
 * por pagar.
 *
 * La importación no tiene archivo ni fila de encabezados (fila_encabezados = 0): la fila guardada es el número de la
 * fila en pantalla, así los mensajes del validador («ya aparece en la fila 3») coinciden con lo que ve el usuario. Se
 * reconoce por su nombre, que no tiene extensión y no puede venir de un archivo subido.
 *
 * Servicios (ESPECIFICACION_SERVICIOS.md): con $servicios cada fila es solo nombre y precio. La importación lleva
 * valores.servicios = true, la unidad «Servicio» y nunca stock; el validador y la confirmación guardan es_servicio.
 */
final class PrepararCargaRapida
{
    public const NOMBRE = 'Carga rápida';

    public const MAX_FILAS = 200;

    /** Campo de la importación => columna de la fila. */
    public const MAPEO = ['nombre' => 0, 'precio_consumidor' => 1, 'stock' => 2, 'codigo_barras' => 3];

    public const MAPEO_SERVICIOS = ['nombre' => 0, 'precio_consumidor' => 1];

    public function __construct(
        private readonly ValidadorImportacion $validador,
        private readonly PrepararImportacionProductos $importacion,
        private readonly GuardarServicio $servicios,
    ) {}

    /**
     * Crea la importación con las filas escritas y la deja en revisión. Las filas vacías se saltan. Si había una
     * revisión anterior de la misma pantalla todavía abierta, se cancela: solo vale la última.
     *
     * @param  array<int, array{nombre?: mixed, precio?: mixed, stock?: mixed, codigo?: mixed}>  $filas  índice de pantalla => fila
     */
    public function crear(User $actor, array $filas, ?int $sucursalId, ?int $anteriorId = null, bool $servicios = false): ImportacionProducto
    {
        Gate::forUser($actor)->authorize('create', Producto::class);

        if ($servicios) {
            Gate::forUser($actor)->authorize('capacidad', Capacidad::Servicios);
        }

        $empresaId = (int) $actor->empresa_id;
        $celdas = [];

        foreach (array_values($filas) as $indice => $fila) {
            $valores = array_map(fn (mixed $valor): string => is_scalar($valor) ? trim((string) $valor) : '', $servicios
                ? [$fila['nombre'] ?? '', $fila['precio'] ?? '']
                : [$fila['nombre'] ?? '', $fila['precio'] ?? '', $fila['stock'] ?? '', $fila['codigo'] ?? '']);

            if (implode('', $valores) !== '') {
                $celdas[$indice + 1] = $valores;
            }
        }

        if ($celdas === []) {
            throw ValidationException::withMessages(['filas' => $servicios ? __('Escribe al menos un servicio.') : __('Escribe al menos un producto.')]);
        }

        if (array_key_last($celdas) > self::MAX_FILAS) {
            throw ValidationException::withMessages(['filas' => $servicios
                ? __('La carga rápida admite hasta :max servicios por vez. Guarda estos y sigue con los demás.', ['max' => self::MAX_FILAS])
                : __('La carga rápida admite hasta :max productos por vez. Guarda estos y sigue con los demás.', ['max' => self::MAX_FILAS])]);
        }

        $usarStock = ! $servicios && collect($celdas)->contains(fn (array $valores): bool => ($valores[self::MAPEO['stock']] ?? '') !== '');
        $sucursal = $usarStock ? $this->sucursal($empresaId, $sucursalId) : null;
        $unidad = $servicios ? $this->servicios->unidad($empresaId) : DB::table('unidades_medida')->where('empresa_id', $empresaId)->where('activa', true)
            ->orderByRaw('nombre = ? desc', ['Unidad'])->orderBy('id')->value('id')
            ?? throw ValidationException::withMessages(['filas' => __('Tu empresa no tiene unidades de medida activas. Activa «Unidad» en Configuración.')]);

        $this->cancelarAnterior($actor, $anteriorId);

        return DB::transaction(function () use ($actor, $empresaId, $celdas, $usarStock, $sucursal, $unidad, $servicios): ImportacionProducto {
            $importacion = new ImportacionProducto;
            $importacion->empresa_id = $empresaId;
            $importacion->usuario_id = $actor->id;
            $importacion->archivo_nombre = self::NOMBRE;
            $importacion->archivo_path = null;
            $importacion->fila_encabezados = 0;
            $importacion->mapeo = $servicios ? self::MAPEO_SERVICIOS : self::MAPEO;
            $importacion->valores = ['categorias' => [], 'unidades' => []] + ($servicios ? ['servicios' => true] : []);
            $importacion->unidad_defecto_id = (int) $unidad;
            $importacion->usar_stock = $usarStock;
            $importacion->sucursal_stock_id = $sucursal;
            $importacion->total_filas = count($celdas);
            $importacion->estado = ImportacionProducto::REVISION;
            $importacion->save();

            $lote = [];

            foreach ($celdas as $fila => $valores) {
                $lote[] = [
                    'empresa_id' => $empresaId,
                    'importacion_id' => $importacion->id,
                    'fila' => $fila,
                    'celdas' => json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
                    'numericas' => null,
                ];
            }

            DB::table('importacion_producto_filas')->insert($lote);

            $importacion->resumen = $this->validador->validar($importacion);
            $importacion->save();

            return $importacion;
        });
    }

    /** La carga rápida no aparece entre las importaciones de archivos ni se abre en esa pantalla. */
    public static function es(ImportacionProducto $importacion): bool
    {
        return $importacion->archivo_nombre === self::NOMBRE && $importacion->archivo_path === null;
    }

    /**
     * La sucursal del stock: la elegida, si es una sucursal activa de la empresa, o la única que tiene. Al confirmar,
     * ResolverSucursal vuelve a comprobarla con los permisos del usuario.
     */
    private function sucursal(int $empresaId, ?int $sucursalId): int
    {
        $activas = DB::table('sucursales')->where('empresa_id', $empresaId)->where('activa', true)->pluck('id')->map(fn ($id): int => (int) $id);

        if ($sucursalId !== null && $activas->contains($sucursalId)) {
            return $sucursalId;
        }

        if ($sucursalId === null && $activas->count() === 1) {
            return $activas->first();
        }

        throw ValidationException::withMessages(['sucursal_id' => __('Elige la sucursal donde está el stock.')]);
    }

    private function cancelarAnterior(User $actor, ?int $anteriorId): void
    {
        $anterior = $anteriorId === null ? null : ImportacionProducto::query()
            ->where('empresa_id', (int) $actor->empresa_id)->where('usuario_id', $actor->id)->find($anteriorId);

        if ($anterior !== null && self::es($anterior) && $anterior->abierta()) {
            $this->importacion->cancelar($actor, $anterior);
        }
    }
}
