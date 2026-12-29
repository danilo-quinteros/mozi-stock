<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Producir sin stock registrado y costo obligatorio (decisión del propietario, 29/12/2026):
 *
 * - empresas.producir_sin_stock: interruptor de Configuración, aparte del de ventas y apagado para todas las empresas.
 * - productos.sin_costo: alguien confirmó que ese material es gratis (p. ej. agua). Con costo 0 y sin esta marca,
 *   producción pide el costo antes de descontar.
 * - El lote «Sin lote (regularización)» puede quedar bajo cero: ahí se anota lo que se usó sin stock registrado de un
 *   material con lote. Un lote con número nunca queda negativo; una restricción CHECK no puede mirar la tabla lotes,
 *   así que lo garantiza LibroLotes, que es el único que escribe estas tablas.
 *
 * Cada paso comprueba si ya se aplicó: en MySQL un ALTER no se deshace si la migración se corta a la mitad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('empresas', 'producir_sin_stock')) {
            Schema::table('empresas', function (Blueprint $table) {
                $table->boolean('producir_sin_stock')->default(false)->after('vender_sin_stock');
            });
        }

        if (! Schema::hasColumn('productos', 'sin_costo')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->boolean('sin_costo')->default(false)->after('costo_promedio');
            });
        }

        $this->quitar('stock_lotes', 'stock_lotes_cantidad_check');
        $this->quitar('movimientos_stock_lotes', 'movimientos_lotes_saldo_check');
        $this->agregar('movimientos_stock_lotes', 'movimientos_lotes_coherencia_check', 'cantidad <> 0 AND saldo_posterior = saldo_anterior + cantidad');
    }

    public function down(): void
    {
        $negativos = DB::table('stock_lotes')->where('cantidad', '<', 0)->exists()
            || DB::table('movimientos_stock_lotes')->where('saldo_anterior', '<', 0)->orWhere('saldo_posterior', '<', 0)->exists();

        // Las restricciones anteriores rechazarían esas filas y el historial no se borra: se avisa antes de tocar nada.
        if ($negativos) {
            throw new RuntimeException('Hay saldos o movimientos por lote en negativo: la restricción anterior no se puede reponer.');
        }

        $this->quitar('movimientos_stock_lotes', 'movimientos_lotes_coherencia_check');
        $this->agregar('movimientos_stock_lotes', 'movimientos_lotes_saldo_check', 'cantidad <> 0 AND saldo_anterior >= 0 AND saldo_posterior >= 0 AND saldo_posterior = saldo_anterior + cantidad');
        $this->agregar('stock_lotes', 'stock_lotes_cantidad_check', 'cantidad >= 0');

        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('sin_costo');
        });
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('producir_sin_stock');
        });
    }

    private function agregar(string $tabla, string $nombre, string $expresion): void
    {
        if (! $this->existe($tabla, $nombre)) {
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} CHECK ({$expresion})");
        }
    }

    private function quitar(string $tabla, string $nombre): void
    {
        if ($this->existe($tabla, $nombre)) {
            DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT {$nombre}");
        }
    }

    private function existe(string $tabla, string $nombre): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', $tabla)
            ->where('CONSTRAINT_NAME', $nombre)
            ->exists();
    }
};
