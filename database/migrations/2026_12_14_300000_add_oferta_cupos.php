<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Oferta de lanzamiento (decisión del propietario, 14/12/2026): 6 meses de prueba gratis con
 * cualquier plan para 20 negocios. El superadmin escribe a mano los cupos que muestra el sitio
 * (nada los descuenta solo); con 0 la oferta termina y el registro vuelve a la prueba normal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ajustes_globales', 'oferta_cupos')) {
            Schema::table('ajustes_globales', function (Blueprint $table) {
                $table->unsignedTinyInteger('oferta_cupos')->default(0)->after('descuento_anual');
            });
        }

        $existe = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', 'ajustes_globales')
            ->where('CONSTRAINT_NAME', 'ajustes_globales_oferta_check')
            ->exists();

        if (! $existe) {
            DB::statement('ALTER TABLE ajustes_globales ADD CONSTRAINT ajustes_globales_oferta_check CHECK (oferta_cupos <= 20)');
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ajustes_globales DROP CONSTRAINT ajustes_globales_oferta_check');

        Schema::table('ajustes_globales', function (Blueprint $table) {
            $table->dropColumn('oferta_cupos');
        });
    }
};
