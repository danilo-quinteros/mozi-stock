<?php

namespace App\Domain\ListasCompartidas;

use App\Domain\CatalogoExterno\Fuentes\MoziStockFuente;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Models\Empresa;
use App\Models\EmpresaProveedorExterno;
use App\Models\Producto;
use App\Models\ProveedorExterno;
use App\Models\ProveedorExternoEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Quién es Cyclone y quién es su distribuidora, y la traducción producto ↔ clave común (§ 4.3). Es el único lugar
 * que hace esa traducción, en los dos sentidos. Todas las consultas van filtradas por la empresa que corresponde.
 *
 * Clave común: el externo_id del catálogo. En Cyclone es el id del sistema anterior (migracion_origenes) o
 * «mz-{id}»; en la distribuidora, producto_vinculos_externos.externo_id.
 */
final class SocioCyclone
{
    public const CODIGO_PROVEEDOR = 'cyclone';

    public static function proveedor(): ?ProveedorExterno
    {
        return ProveedorExterno::query()->where('codigo', self::CODIGO_PROVEEDOR)->first();
    }

    /** Id de la empresa marcada como Cyclone, o null si ninguna lo está. */
    public static function empresaId(): ?int
    {
        $id = ProveedorExternoEmpresa::query()
            ->join('proveedores_externos', 'proveedores_externos.id', '=', 'proveedor_externo_empresas.proveedor_externo_id')
            ->where('proveedores_externos.codigo', self::CODIGO_PROVEEDOR)
            ->value('proveedor_externo_empresas.empresa_id');

        return $id === null ? null : (int) $id;
    }

    /** La empresa es Cyclone (marcada) y está activa. */
    public static function esCyclone(?int $empresaId): bool
    {
        return $empresaId !== null && self::empresaId() === $empresaId
            && Empresa::query()->whereKey($empresaId)->where('activa', true)->exists();
    }

    /** Distribuidora: vínculo activo con el proveedor Cyclone, empresa activa y Cyclone marcada. */
    public static function esDistribuidora(?int $empresaId): bool
    {
        if ($empresaId === null || self::empresaId() === null) {
            return false;
        }

        $proveedorId = self::proveedor()?->id;

        return $proveedorId !== null
            && EmpresaProveedorExterno::withoutGlobalScopes()->where('empresa_id', $empresaId)
                ->where('proveedor_externo_id', $proveedorId)->where('activo', true)->exists()
            && Empresa::query()->whereKey($empresaId)->where('activa', true)->exists();
    }

    /**
     * Claves de productos de Cyclone (solo activos de venta).
     *
     * @param  list<int>  $productoIds
     * @return array<int, string> producto_id => clave
     */
    public static function clavesCyclone(int $cycloneId, array $productoIds): array
    {
        if ($productoIds === []) {
            return [];
        }

        return DB::table('productos as p')
            ->leftJoin('migracion_origenes as mo', function ($join) use ($cycloneId): void {
                $join->on('mo.destino_id', '=', 'p.id')->where('mo.empresa_id', $cycloneId)
                    ->where('mo.sistema', MigrarCyclone::SISTEMA)->where('mo.entidad', 'producto');
            })
            ->where('p.empresa_id', $cycloneId)->whereIn('p.id', $productoIds)
            ->where('p.activo', true)->where('p.clase', Producto::CLASE_VENTA)
            ->get(['p.id', 'mo.origen_id'])
            ->mapWithKeys(fn (object $f): array => [(int) $f->id => $f->origen_id !== null ? (string) $f->origen_id : MoziStockFuente::PREFIJO_NUEVO.$f->id])
            ->all();
    }

    /**
     * Productos de Cyclone por clave (solo activos de venta).
     *
     * @param  list<string>  $claves
     * @return array<string, int> clave => producto_id
     */
    public static function productosCyclone(int $cycloneId, array $claves): array
    {
        $nuevos = [];
        $migrados = [];

        foreach ($claves as $clave) {
            if (str_starts_with($clave, MoziStockFuente::PREFIJO_NUEVO)) {
                $id = substr($clave, strlen(MoziStockFuente::PREFIJO_NUEVO));
                if (ctype_digit($id)) {
                    $nuevos[(int) $id] = $clave;
                }
            } else {
                $migrados[] = $clave;
            }
        }

        $porId = [];
        if ($migrados !== []) {
            // Un producto migrado se nombra siempre por su id anterior, nunca por «mz-».
            foreach (DB::table('migracion_origenes')->where('empresa_id', $cycloneId)->where('sistema', MigrarCyclone::SISTEMA)
                ->where('entidad', 'producto')->whereIn('origen_id', $migrados)->get(['origen_id', 'destino_id']) as $fila) {
                $porId[(int) $fila->destino_id] = (string) $fila->origen_id;
            }
        }

        $porId += $nuevos;

        if ($porId === []) {
            return [];
        }

        $vigentes = self::clavesCyclone($cycloneId, array_keys($porId));
        $resultado = [];

        foreach ($porId as $id => $clave) {
            if (($vigentes[$id] ?? null) === $clave) {
                $resultado[$clave] = $id;
            }
        }

        return $resultado;
    }

    /**
     * Claves de los productos de una distribuidora enlazados con el catálogo de Cyclone.
     *
     * @param  list<int>  $productoIds
     * @return array<int, string> producto_id => clave
     */
    public static function clavesDistribuidora(int $empresaId, array $productoIds): array
    {
        $proveedorId = self::proveedor()?->id;

        if ($productoIds === [] || $proveedorId === null) {
            return [];
        }

        return DB::table('producto_vinculos_externos')->where('empresa_id', $empresaId)
            ->where('proveedor_externo_id', $proveedorId)->whereIn('producto_id', $productoIds)
            ->pluck('externo_id', 'producto_id')->map(fn ($c): string => (string) $c)->all();
    }

    /**
     * Productos activos de una distribuidora por clave.
     *
     * @param  list<string>  $claves
     * @return array<string, int> clave => producto_id
     */
    public static function productosDistribuidora(int $empresaId, array $claves): array
    {
        $proveedorId = self::proveedor()?->id;

        if ($claves === [] || $proveedorId === null) {
            return [];
        }

        return DB::table('producto_vinculos_externos as v')
            ->join('productos as p', function ($join) use ($empresaId): void {
                $join->on('p.id', '=', 'v.producto_id')->where('p.empresa_id', $empresaId);
            })
            ->where('v.empresa_id', $empresaId)->where('v.proveedor_externo_id', $proveedorId)
            ->whereIn('v.externo_id', $claves)->where('p.activo', true)->where('p.clase', Producto::CLASE_VENTA)
            ->pluck('v.producto_id', 'v.externo_id')->mapWithKeys(fn ($id, $clave): array => [(string) $clave => (int) $id])->all();
    }
}
