<?php

namespace App\Domain\CatalogoExterno\Fuentes;

use App\Domain\CatalogoExterno\Contratos\FuenteCatalogoExterno;
use App\Domain\CatalogoExterno\DTOs\ProductoExternoDto;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Models\Producto;
use App\Models\ProveedorExterno;
use App\Models\ProveedorExternoEmpresa;
use App\Support\Decimal;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Catálogo de las distribuidoras leído de los productos de la empresa marcada como el proveedor (§ 4.2),
 * en lugar de la API de su sistema anterior.
 *
 * - Solo productos activos de venta. Lo que deja de venir queda «no disponible» con la regla de siempre.
 * - Lista blanca: nombre, código, descripción, presentación, línea, foto y estado. Nunca precio, costo, stock
 *   ni proveedor: la consulta ni siquiera los selecciona.
 * - Clave: el id del sistema anterior si el producto fue migrado (los enlaces de las distribuidoras siguen
 *   valiendo); si no, «mz-{id}».
 */
final class MoziStockFuente implements FuenteCatalogoExterno
{
    public const PREFIJO_NUEVO = 'mz-';

    public const ESQUEMA_FOTO = 'mozistock://producto/';

    private const MAX_BYTES_IMAGEN = 3145728; // 3 MB, igual que la API

    private const LOTE = 500;

    public function obtenerProductos(ProveedorExterno $proveedor): Generator
    {
        $empresaId = ProveedorExternoEmpresa::query()->where('proveedor_externo_id', $proveedor->id)->value('empresa_id');

        if ($empresaId === null) {
            throw new RuntimeException("Ninguna empresa está marcada como {$proveedor->nombre}.");
        }

        $empresaId = (int) $empresaId;

        $consulta = DB::table('productos as p')
            ->leftJoin('categorias as c', function ($join) use ($empresaId): void {
                $join->on('c.id', '=', 'p.categoria_id')->where('c.empresa_id', $empresaId);
            })
            ->leftJoin('unidades_medida as um', function ($join) use ($empresaId): void {
                $join->on('um.id', '=', 'p.unidad_medida_id')->where('um.empresa_id', $empresaId);
            })
            ->leftJoin('migracion_origenes as mo', function ($join) use ($empresaId): void {
                $join->on('mo.destino_id', '=', 'p.id')
                    ->where('mo.empresa_id', $empresaId)
                    ->where('mo.sistema', MigrarCyclone::SISTEMA)
                    ->where('mo.entidad', 'producto');
            })
            ->where('p.empresa_id', $empresaId)
            ->where('p.activo', true)
            ->where('p.clase', Producto::CLASE_VENTA)
            ->select([
                'p.id', 'p.sku', 'p.nombre', 'p.contenido', 'p.tipo_venta', 'p.descripcion', 'p.imagen_path', 'p.updated_at',
                'c.nombre as categoria', 'um.abreviatura as unidad', 'um.unidad_medida_sin', 'mo.origen_id',
            ]);

        foreach ($consulta->lazyById(self::LOTE, 'p.id', 'id') as $fila) {
            yield new ProductoExternoDto(
                externoId: $fila->origen_id !== null ? (string) $fila->origen_id : self::PREFIJO_NUEVO.$fila->id,
                codigo: filled($fila->sku) ? (string) $fila->sku : null,
                nombre: (string) $fila->nombre,
                descripcion: filled($fila->descripcion) ? (string) $fila->descripcion : null,
                fotoUrl: filled($fila->imagen_path) ? self::urlFoto((int) $fila->id, (string) $fila->imagen_path) : null,
                presentacion: self::presentacion($fila->tipo_venta, $fila->contenido, $fila->unidad),
                linea: filled($fila->categoria) ? (string) $fila->categoria : null,
                activo: true,
                origenUpdatedAt: $fila->updated_at !== null ? (string) $fila->updated_at : null,
                unidadSiat: $fila->unidad_medida_sin !== null ? (string) $fila->unidad_medida_sin : null,
            );
        }
    }

    /**
     * Presentación en el formato que ya entiende InterpretePresentacion: «350g», «4.5L» (envasado, por unidad) o
     * solo la unidad («L», «kg») para lo que se vende por peso o medida.
     */
    public static function presentacion(?string $tipoVenta, ?string $contenido, ?string $unidad): ?string
    {
        $unidad = trim((string) $unidad);

        if ($unidad === '') {
            return null;
        }

        if ($tipoVenta === 'medida') {
            return $unidad;
        }

        if ($contenido !== null && $contenido !== '' && Decimal::comparar($contenido, '0') > 0) {
            return Decimal::simple($contenido).$unidad;
        }

        // Sin contenido: «und.», «cj.» o «paq.» se dicen con la palabra que el intérprete reconoce.
        return match (mb_strtolower(rtrim($unidad, '.'))) {
            'und' => 'und',
            'cj' => 'caja',
            'paq' => 'paquete',
            default => null,
        };
    }

    /**
     * Referencia interna a la foto. Lleva una huella del archivo: si la empresa cambia la foto, cambia la URL y la
     * descarga central la vuelve a copiar (la regla de siempre compara la URL).
     */
    public static function urlFoto(int $productoId, string $imagenPath): string
    {
        return self::ESQUEMA_FOTO.$productoId.'?v='.substr(hash('sha256', $imagenPath), 0, 12);
    }

    /**
     * Lee la foto del almacenamiento privado de la empresa marcada. Un producto de otra empresa (no marcada) nunca
     * se lee, aunque alguien escriba su id en la URL.
     */
    public function descargarImagen(string $url, ?string $token = null): ?string
    {
        if (! str_starts_with($url, self::ESQUEMA_FOTO)) {
            return null;
        }

        $id = strtok(substr($url, strlen(self::ESQUEMA_FOTO)), '?');
        if ($id === false || ! ctype_digit($id)) {
            return null;
        }

        $ruta = DB::table('productos as p')
            ->join('proveedor_externo_empresas as pee', 'pee.empresa_id', '=', 'p.empresa_id')
            ->where('p.id', (int) $id)
            ->value('p.imagen_path');

        if (! is_string($ruta) || $ruta === '') {
            return null;
        }

        $disco = Storage::disk('local');
        if (! $disco->exists($ruta) || $disco->size($ruta) > self::MAX_BYTES_IMAGEN) {
            return null;
        }

        $contenido = $disco->get($ruta);
        if ($contenido === null) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenido);

        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ? $contenido : null;
    }
}
