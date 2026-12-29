<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Vender sin stock registrado (decisión del propietario, 29/12/2026):
 *
 * - empresas.vender_sin_stock: interruptor de Configuración, apagado para todas las empresas. Apagado, nada cambia.
 * - El saldo total por sucursal (stock_niveles) y su historial (movimientos_stock) pueden quedar bajo cero. Las
 *   restricciones conservan lo demás: mínimo no negativo, movimiento distinto de cero y saldos que cuadran.
 *   Quién puede dejarlo negativo lo decide LibroStock (solo la venta autorizada); la base ya no lo impide.
 * - Los saldos por lote (stock_lotes, movimientos_lotes) no cambian: un lote nunca queda negativo.
 *
 * Cada paso comprueba si ya se aplicó: en MySQL un ALTER no se deshace si la migración se corta a la mitad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('empresas', 'vender_sin_stock')) {
            Schema::table('empresas', function (Blueprint $table) {
                $table->boolean('vender_sin_stock')->default(false)->after('siat_habilitado');
            });
        }

        $this->quitar('stock_niveles', 'stock_niveles_cantidad_check');
        $this->agregar('stock_niveles', 'stock_niveles_minimo_check', 'stock_minimo IS NULL OR stock_minimo >= 0');
        $this->quitar('movimientos_stock', 'movimientos_saldo_check');
        $this->agregar('movimientos_stock', 'movimientos_coherencia_check', 'cantidad <> 0 AND saldo_posterior = saldo_anterior + cantidad');
    }

    public function down(): void
    {
        $negativos = DB::table('stock_niveles')->where('cantidad', '<', 0)->exists()
            || DB::table('movimientos_stock')->where('saldo_anterior', '<', 0)->orWhere('saldo_posterior', '<', 0)->exists();

        // Las restricciones anteriores rechazarían esas filas y el historial no se borra: se avisa antes de tocar nada.
        if ($negativos) {
            throw new RuntimeException('Hay saldos o movimientos con stock negativo: la restricción anterior no se puede reponer.');
        }

        $this->quitar('movimientos_stock', 'movimientos_coherencia_check');
        $this->agregar('movimientos_stock', 'movimientos_saldo_check', 'cantidad <> 0 AND saldo_anterior >= 0 AND saldo_posterior >= 0 AND saldo_posterior = saldo_anterior + cantidad');
        $this->quitar('stock_niveles', 'stock_niveles_minimo_check');
        $this->agregar('stock_niveles', 'stock_niveles_cantidad_check', 'cantidad >= 0 AND (stock_minimo IS NULL OR stock_minimo >= 0)');

        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('vender_sin_stock');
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
