<?php

use App\Support\RestriccionCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Anular y corregir egresos (decisión del propietario, 29/12/2026), igual que las compras: un egreso nunca se edita ni
 * se borra; se anula, con quién, cuándo y por qué, y si fue una corrección otro egreso lo reemplaza.
 *
 * - egresos.anulado_at / anulado_por / motivo_anulacion: los tres juntos, o ninguno.
 * - egresos.corrige_egreso_id: en el egreso nuevo, el que reemplaza. Único: un egreso se corrige una sola vez (el
 *   corregido se puede volver a corregir).
 * - cuentas_pagar: la deuda de un egreso se anula junto con él. Era el único origen que no lo admitía.
 *
 * Cada paso comprueba si ya se aplicó: en MySQL un ALTER no se deshace si la migración se corta a la mitad.
 */
return new class extends Migration
{
    private const CUENTA = "total_documento > 0 AND pagado_origen >= 0 AND saldo_pendiente >= 0 AND pagado_origen + saldo_pendiente <= total_documento AND ((origen = 'compra' AND compra_id IS NOT NULL AND egreso_id IS NULL) OR (origen = 'egreso' AND egreso_id IS NOT NULL AND compra_id IS NULL) OR (origen = 'manual' AND compra_id IS NULL AND egreso_id IS NULL))";

    public function up(): void
    {
        if (! Schema::hasColumn('egresos', 'anulado_at')) {
            Schema::table('egresos', function (Blueprint $table) {
                $table->timestamp('anulado_at')->nullable();
                $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('motivo_anulacion', 200)->nullable();
            });
        }

        if (! Schema::hasColumn('egresos', 'corrige_egreso_id')) {
            Schema::table('egresos', function (Blueprint $table) {
                $table->unsignedBigInteger('corrige_egreso_id')->nullable();
                $table->unique(['empresa_id', 'corrige_egreso_id'], 'egresos_corrige_unique');
                $table->foreign(['empresa_id', 'corrige_egreso_id'], 'egresos_corrige_foreign')
                    ->references(['empresa_id', 'id'])->on('egresos')->restrictOnDelete();
            });
        }

        RestriccionCheck::quitar('egresos', 'egresos_anulacion_check');
        DB::statement('ALTER TABLE egresos ADD CONSTRAINT egresos_anulacion_check CHECK ((anulado_at IS NULL AND anulado_por IS NULL AND motivo_anulacion IS NULL) OR (anulado_at IS NOT NULL AND anulado_por IS NOT NULL AND motivo_anulacion IS NOT NULL))');
        RestriccionCheck::quitar('cuentas_pagar', 'cuentas_pagar_check');
        DB::statement('ALTER TABLE cuentas_pagar ADD CONSTRAINT cuentas_pagar_check CHECK ('.self::CUENTA.')');
    }

    public function down(): void
    {
        // Sin estas columnas un egreso anulado volvería a contar como vigente: se avisa antes de tocar nada.
        if (DB::table('egresos')->whereNotNull('anulado_at')->exists()) {
            throw new RuntimeException('Hay egresos anulados o corregidos: quitar estas columnas los volvería a contar como vigentes.');
        }

        RestriccionCheck::quitar('cuentas_pagar', 'cuentas_pagar_check');
        DB::statement('ALTER TABLE cuentas_pagar ADD CONSTRAINT cuentas_pagar_check CHECK ('.self::CUENTA." AND (anulado_at IS NULL OR origen <> 'egreso'))");
        RestriccionCheck::quitar('egresos', 'egresos_anulacion_check');

        Schema::table('egresos', function (Blueprint $table) {
            $table->dropForeign('egresos_corrige_foreign');
            $table->dropUnique('egresos_corrige_unique');
            $table->dropConstrainedForeignId('anulado_por');
            $table->dropColumn(['anulado_at', 'motivo_anulacion', 'corrige_egreso_id']);
        });
    }
};
