<?php

use App\Support\RestriccionCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Servicios, etapa SV1 (ESPECIFICACION_SERVICIOS.md § 5 y § 7).
 *
 * - productos.es_servicio: un servicio es un producto de venta que nunca controla stock y no es variante de un modelo.
 *   Todos los productos actuales quedan en false: nada cambia para ellos.
 * - Rubro «servicios» y capacidad «servicios»: solo amplían los CHECK; ninguna empresa cambia de rubro ni de funciones.
 *
 * Sin índice nuevo: los listados ya usan (empresa_id, clase, activo, nombre) y la marca es un booleano de baja
 * selectividad que se filtra sobre esas filas.
 */
return new class extends Migration
{
    private const RUBROS = "'general', 'ropa', 'farmacia', 'distribuidora', 'restaurante', 'fabrica'";

    private const CAPACIDADES = "'variantes', 'lotes_vencimientos', 'despachos', 'cocina', 'produccion'";

    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->boolean('es_servicio')->default(false)->after('clase');
        });

        if (! $this->esMysql()) {
            return;
        }

        DB::statement("ALTER TABLE productos ADD CONSTRAINT productos_servicio_check CHECK (es_servicio = 0 OR (controla_stock = 0 AND clase = 'venta' AND modelo_id IS NULL))");
        RestriccionCheck::quitar('empresas', 'empresas_rubro_check');
        DB::statement('ALTER TABLE empresas ADD CONSTRAINT empresas_rubro_check CHECK (rubro IN ('.self::RUBROS.", 'servicios'))");
        RestriccionCheck::quitar('empresa_capacidades', 'empresa_capacidades_capacidad_check');
        DB::statement('ALTER TABLE empresa_capacidades ADD CONSTRAINT empresa_capacidades_capacidad_check CHECK (capacidad IN ('.self::CAPACIDADES.", 'servicios'))");
    }

    /**
     * Las empresas del rubro vuelven a «Tienda» (general) y pierden la capacidad; sus servicios quedan como productos
     * sin control de stock, que se siguen vendiendo igual.
     */
    public function down(): void
    {
        if ($this->esMysql()) {
            DB::table('empresas')->where('rubro', 'servicios')->update(['rubro' => 'general']);
            DB::table('empresa_capacidades')->where('capacidad', 'servicios')->delete();
            RestriccionCheck::quitar('empresa_capacidades', 'empresa_capacidades_capacidad_check');
            DB::statement('ALTER TABLE empresa_capacidades ADD CONSTRAINT empresa_capacidades_capacidad_check CHECK (capacidad IN ('.self::CAPACIDADES.'))');
            RestriccionCheck::quitar('empresas', 'empresas_rubro_check');
            DB::statement('ALTER TABLE empresas ADD CONSTRAINT empresas_rubro_check CHECK (rubro IN ('.self::RUBROS.'))');
            RestriccionCheck::quitar('productos', 'productos_servicio_check');
        }

        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('es_servicio');
        });
    }

    private function esMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
