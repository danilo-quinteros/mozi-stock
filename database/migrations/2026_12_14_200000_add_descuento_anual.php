<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Descuento por pago anual (decisión del propietario, 14/12/2026): el superadmin configura un
 * porcentaje entero en Configuración global; al pagar 12 meses se descuenta ese porcentaje del
 * precio del plan (los extras no llevan descuento). El sitio publica el mismo precio que se cobra.
 * Cada comprobante guarda el porcentaje y el importe descontados al enviarse.
 *
 * Reanudable: en MySQL los ALTER no se deshacen si un paso falla, así que cada paso comprueba si
 * ya está hecho.
 */
return new class extends Migration
{
    private const DESGLOSE = 'sucursales_extra IS NOT NULL AND precio_sucursal_extra IS NOT NULL AND paquetes_usuarios IS NOT NULL AND precio_paquete_usuarios IS NOT NULL'
        .' AND precio_mensual = precio_plan + sucursales_extra * precio_sucursal_extra + paquetes_usuarios * precio_paquete_usuarios';

    private const ESTADOS = "(estado = 'pendiente' AND revisado_por IS NULL AND revisado_en IS NULL AND vencimiento_nuevo IS NULL)"
        ." OR (estado = 'aprobado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND vencimiento_anterior IS NOT NULL"
        ." AND (vencimiento_nuevo > vencimiento_anterior OR (tipo = 'extras' AND vencimiento_nuevo = vencimiento_anterior)))"
        ." OR (estado = 'rechazado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND motivo_rechazo IS NOT NULL AND vencimiento_nuevo IS NULL)";

    public function up(): void
    {
        if (! Schema::hasColumn('ajustes_globales', 'descuento_anual')) {
            Schema::table('ajustes_globales', function (Blueprint $table) {
                // Porcentaje entero sobre el precio del plan al pagar 12 meses; 0 = sin pago anual con descuento.
                $table->unsignedTinyInteger('descuento_anual')->default(0)->after('correo_contacto');
            });
        }

        if (! Schema::hasColumn('pagos_saas', 'descuento_porcentaje')) {
            Schema::table('pagos_saas', function (Blueprint $table) {
                $table->unsignedTinyInteger('descuento_porcentaje')->default(0)->after('precio_paquete_usuarios');
            });
        }

        if (! Schema::hasColumn('pagos_saas', 'descuento_importe')) {
            Schema::table('pagos_saas', function (Blueprint $table) {
                $table->decimal('descuento_importe', 18, 2)->default(0)->after('descuento_porcentaje');
            });
        }

        $this->quitarChecks('pagos_saas');
        $this->quitarChecks('ajustes_globales', 'ajustes_globales_descuento_check');

        $desglose = self::DESGLOSE;
        // Sin descuento: importe = mensualidad × meses. Con descuento: solo 12 meses, sobre el plan, redondeado a centavos.
        $descuento = '(descuento_porcentaje = 0 AND descuento_importe = 0)'
            .' OR (meses = 12 AND precio_plan IS NOT NULL AND descuento_porcentaje BETWEEN 1 AND 90'
            .' AND descuento_importe = ROUND(precio_plan * 12 * descuento_porcentaje / 100, 2))';

        DB::statement('ALTER TABLE pagos_saas ADD CONSTRAINT pagos_saas_check CHECK (precio_mensual > 0 AND importe > 0 AND archivo_bytes > 0 AND ('
            ."(tipo = 'renovacion' AND meses BETWEEN 1 AND 12 AND importe = precio_mensual * meses - descuento_importe"
            ." AND (precio_plan IS NULL OR ({$desglose})) AND ({$descuento}))"
            ." OR (tipo = 'extras' AND meses IS NULL AND precio_plan IS NOT NULL AND {$desglose} AND descuento_porcentaje = 0 AND descuento_importe = 0)"
            .') AND ('.self::ESTADOS.'))');

        DB::statement('ALTER TABLE ajustes_globales ADD CONSTRAINT ajustes_globales_descuento_check CHECK (descuento_anual <= 90)');
    }

    public function down(): void
    {
        $this->quitarChecks('ajustes_globales', 'ajustes_globales_descuento_check');
        $this->quitarChecks('pagos_saas');

        Schema::table('pagos_saas', function (Blueprint $table) {
            $table->dropColumn(['descuento_porcentaje', 'descuento_importe']);
        });

        Schema::table('ajustes_globales', function (Blueprint $table) {
            $table->dropColumn('descuento_anual');
        });

        $desglose = self::DESGLOSE;
        DB::statement('ALTER TABLE pagos_saas ADD CONSTRAINT pagos_saas_check CHECK (precio_mensual > 0 AND importe > 0 AND archivo_bytes > 0 AND ('
            ."(tipo = 'renovacion' AND meses BETWEEN 1 AND 12 AND importe = precio_mensual * meses AND (precio_plan IS NULL OR ({$desglose})))"
            ." OR (tipo = 'extras' AND meses IS NULL AND precio_plan IS NOT NULL AND {$desglose})"
            .') AND ('.self::ESTADOS.'))');
    }

    /**
     * CHECK de la tabla, se llamen como se llamen (MySQL 8 y MariaDB los listan en TABLE_CONSTRAINTS).
     */
    private function quitarChecks(string $tabla, ?string $solo = null): void
    {
        $nombres = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', $tabla)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->when($solo !== null, fn ($q) => $q->where('CONSTRAINT_NAME', $solo))
            ->pluck('CONSTRAINT_NAME');

        foreach ($nombres as $nombre) {
            DB::statement("ALTER TABLE `{$tabla}` DROP CONSTRAINT `{$nombre}`");
        }
    }
};
