<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Costo unitario de las compras con hasta 6 decimales (decisión del propietario, 29/12/2026): una materia prima que se
 * mide en ml o g cuesta menos de un céntimo (Bs 0,0018 por ml). Es la precisión que ya usa Producción en
 * productos.costo_promedio y en las órdenes. El subtotal, el total, la caja y la deuda siguen en céntimos.
 *
 * DECIMAL(22,6) conserva los 16 enteros que admitía DECIMAL(18,2); los costos guardados no cambian (1.80 = 1.800000).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compra_items', function (Blueprint $table) {
            $table->decimal('costo_unitario', 22, 6)->change();
        });
    }

    public function down(): void
    {
        // Volver a 2 decimales redondearía esos costos sin avisar (0,0018 pasaría a 0,00): se rechaza antes de tocar nada.
        if (DB::table('compra_items')->whereRaw('costo_unitario <> ROUND(costo_unitario, 2)')->exists()) {
            throw new RuntimeException('Hay compras con costos de más de 2 decimales: volver atrás los perdería.');
        }

        Schema::table('compra_items', function (Blueprint $table) {
            $table->decimal('costo_unitario', 18, 2)->change();
        });
    }
};
