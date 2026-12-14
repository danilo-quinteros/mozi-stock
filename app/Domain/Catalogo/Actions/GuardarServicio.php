<?php

namespace App\Domain\Catalogo\Actions;

use App\Enums\Capacidad;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de servicios (ESPECIFICACION_SERVICIOS.md § 4). Un servicio es un producto de venta con
 * es_servicio = true: reutiliza GuardarProducto (auditoría, código automático, imagen, precios), con los datos del
 * formulario reducido.
 *
 * - Exige la capacidad Servicios y el permiso de crear o editar productos (policy de GuardarProducto).
 * - Nunca controla stock, no lleva marca, código de barras, contenido, stock inicial, mínimos, lotes ni variantes:
 *   GuardarProducto lo fuerza aunque la petición traiga otros valores.
 * - Unidad: «Servicio» de la empresa (código SIN 58, «UNIDAD (SERVICIOS)»), creada con el primer servicio si no
 *   existe. Al editar se conserva la unidad que ya tiene.
 * - La edición solo acepta servicios: un producto no se edita como servicio ni al revés (P4).
 */
final class GuardarServicio
{
    /** Unidad que se crea para los servicios; 58 es «UNIDAD (SERVICIOS)» en el catálogo del SIN. */
    public const UNIDAD = ['nombre' => 'Servicio', 'abreviatura' => 'serv.', 'admite_decimales' => false, 'unidad_medida_sin' => 58];

    public function __construct(private readonly GuardarProducto $productos) {}

    /**
     * @param  array<string, mixed>  $datos  nombre, sku, sku_auto, categoria_id, descripcion, precio_consumidor, precio_minorista, precio_mayorista
     */
    public function crear(User $actor, array $datos, ?UploadedFile $imagen = null): Producto
    {
        Gate::forUser($actor)->authorize('capacidad', Capacidad::Servicios);
        Gate::forUser($actor)->authorize('create', Producto::class);

        return $this->productos->crear($actor, $this->datos($datos) + [
            'es_servicio' => true,
            'unidad_medida_id' => $this->unidad((int) $actor->empresa_id),
        ], $imagen);
    }

    /**
     * @param  array<string, mixed>  $datos  los de crear() más activo
     */
    public function actualizar(User $actor, Producto $servicio, array $datos, ?UploadedFile $imagen = null, bool $quitarImagen = false): Producto
    {
        Gate::forUser($actor)->authorize('capacidad', Capacidad::Servicios);
        abort_unless($servicio->es_servicio && $servicio->empresa_id === $actor->empresa_id, 404);

        return $this->productos->actualizar($actor, $servicio, $this->datos($datos) + [
            'unidad_medida_id' => $servicio->unidad_medida_id,
            'activo' => (bool) ($datos['activo'] ?? $servicio->activo),
        ], $imagen, $quitarImagen);
    }

    /**
     * Datos de GuardarProducto. Los campos que un servicio no usa van vacíos para que nada quede de una petición
     * manipulada.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function datos(array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));

        if ($nombre === '' || mb_strlen($nombre) > 150) {
            throw ValidationException::withMessages(['nombre' => __('Escribe el nombre del servicio (hasta 150 caracteres).')]);
        }

        $sku = trim((string) ($datos['sku'] ?? ''));

        return [
            'nombre' => $nombre,
            'sku' => $sku,
            'sku_auto' => $sku === '' && (bool) ($datos['sku_auto'] ?? true),
            'marca' => null,
            'codigo_barras' => null,
            'contenido' => null,
            'tipo_venta' => 'unidad',
            'categoria_id' => $datos['categoria_id'] ?? null,
            'descripcion' => (string) ($datos['descripcion'] ?? ''),
            'precio_consumidor' => $datos['precio_consumidor'] ?? null,
            'precio_minorista' => $datos['precio_minorista'] ?? null,
            'precio_mayorista' => $datos['precio_mayorista'] ?? null,
            'stock_minimo' => '0',
            'controla_stock' => false,
            'controla_vencimiento' => false,
        ];
    }

    /**
     * Unidad «Servicio» de la empresa (por nombre, aunque esté inactiva). Si dos altas simultáneas la crean a la vez,
     * el índice único (empresa_id, nombre) deja pasar una y la otra la vuelve a leer. También la usa la carga rápida.
     */
    public function unidad(int $empresaId): int
    {
        if (($id = $this->unidadExistente($empresaId)) !== null) {
            return $id;
        }

        try {
            $unidad = new UnidadMedida(self::UNIDAD);
            $unidad->empresa_id = $empresaId;
            $unidad->save();

            return $unidad->id;
        } catch (UniqueConstraintViolationException) {
            // Otra alta simultánea la acaba de crear.
            return (int) $this->consultaUnidad($empresaId)->valueOrFail('id');
        }
    }

    private function unidadExistente(int $empresaId): ?int
    {
        $id = $this->consultaUnidad($empresaId)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return Builder<UnidadMedida>
     */
    private function consultaUnidad(int $empresaId): Builder
    {
        return UnidadMedida::withoutGlobalScopes()->where('empresa_id', $empresaId)->where('nombre', self::UNIDAD['nombre']);
    }
}
