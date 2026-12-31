<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Vender sin stock también los productos con lote y vencimiento (decisión del propietario, 31/12/2026).
 *
 * empresas.vender_sin_stock_lotes: segunda casilla de «Ventas» en Mi empresa, apagada para todas. Solo cuenta con
 * vender_sin_stock encendido. Lo que falta queda en el lote «Sin lote» bajo cero, igual que en producción: las
 * restricciones de stock_lotes ya lo admiten desde 2026_12_29_110000.
 *
 * Volver atrás solo quita la casilla: los saldos «Sin lote» que quedaron bajo cero siguen siendo válidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('empresas', 'vender_sin_stock_lotes')) {
            Schema::table('empresas', function (Blueprint $table) {
                $table->boolean('vender_sin_stock_lotes')->default(false)->after('vender_sin_stock');
            });
        }
    }

    public function down(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('vender_sin_stock_lotes');
        });
    }
};
