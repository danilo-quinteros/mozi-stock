<?php

use App\Support\RestriccionCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Anular y corregir compras (decisión del propietario, 29/12/2026). Una compra nunca se edita ni se borra: se anula,
 * con quién, cuándo y por qué, y si fue una corrección otra compra la reemplaza.
 *
 * - compras.anulado_at / anulado_por / motivo_anulacion: los tres juntos, o ninguno.
 * - compras.operacion_anulacion_id: la operación de inventario que sacó lo que esa compra había ingresado.
 * - compras.corrige_compra_id: en la compra nueva, la que reemplaza. Única: una compra se corrige una sola vez (la
 *   corregida se puede volver a corregir).
 * - cuentas_pagar: la deuda de una compra se anula junto con ella. Hasta ahora solo se anulaban las manuales; las de
 *   egresos siguen sin poder anularse.
 *
 * Cada paso comprueba si ya se aplicó: en MySQL un ALTER no se deshace si la migración se corta a la mitad.
 */
return new class extends Migration
{
    private const CUENTA = "total_documento > 0 AND pagado_origen >= 0 AND saldo_pendiente >= 0 AND pagado_origen + saldo_pendiente <= total_documento AND ((origen = 'compra' AND compra_id IS NOT NULL AND egreso_id IS NULL) OR (origen = 'egreso' AND egreso_id IS NOT NULL AND compra_id IS NULL) OR (origen = 'manual' AND compra_id IS NULL AND egreso_id IS NULL))";

    public function up(): void
    {
        if (! Schema::hasColumn('compras', 'anulado_at')) {
            Schema::table('compras', function (Blueprint $table) {
                $table->timestamp('anulado_at')->nullable();
                $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('motivo_anulacion', 200)->nullable();
            });
        }

        if (! Schema::hasColumn('compras', 'operacion_anulacion_id')) {
            Schema::table('compras', function (Blueprint $table) {
                $table->unsignedBigInteger('operacion_anulacion_id')->nullable();
                $table->unique(['empresa_id', 'operacion_anulacion_id'], 'compras_operacion_anulacion_unique');
                $table->foreign(['empresa_id', 'operacion_anulacion_id'], 'compras_operacion_anulacion_foreign')
                    ->references(['empresa_id', 'id'])->on('operaciones_inventario')->restrictOnDelete();
            });
        }

        if (! Schema::hasColumn('compras', 'corrige_compra_id')) {
            Schema::table('compras', function (Blueprint $table) {
                $table->unsignedBigInteger('corrige_compra_id')->nullable();
                $table->unique(['empresa_id', 'corrige_compra_id'], 'compras_corrige_unique');
                $table->foreign(['empresa_id', 'corrige_compra_id'], 'compras_corrige_foreign')
                    ->references(['empresa_id', 'id'])->on('compras')->restrictOnDelete();
            });
        }

        RestriccionCheck::quitar('compras', 'compras_anulacion_check');
        DB::statement('ALTER TABLE compras ADD CONSTRAINT compras_anulacion_check CHECK ((anulado_at IS NULL AND anulado_por IS NULL AND motivo_anulacion IS NULL AND operacion_anulacion_id IS NULL) OR (anulado_at IS NOT NULL AND anulado_por IS NOT NULL AND motivo_anulacion IS NOT NULL AND operacion_anulacion_id IS NOT NULL))');
        RestriccionCheck::quitar('cuentas_pagar', 'cuentas_pagar_check');
        DB::statement('ALTER TABLE cuentas_pagar ADD CONSTRAINT cuentas_pagar_check CHECK ('.self::CUENTA." AND (anulado_at IS NULL OR origen <> 'egreso'))");
    }

    public function down(): void
    {
        // Sin estas columnas una compra anulada volvería a contar como vigente: se avisa antes de tocar nada.
        if (DB::table('compras')->whereNotNull('anulado_at')->exists()) {
            throw new RuntimeException('Hay compras anuladas o corregidas: quitar estas columnas las volvería a contar como vigentes.');
        }

        RestriccionCheck::quitar('cuentas_pagar', 'cuentas_pagar_check');
        DB::statement('ALTER TABLE cuentas_pagar ADD CONSTRAINT cuentas_pagar_check CHECK ('.self::CUENTA." AND (anulado_at IS NULL OR origen = 'manual'))");
        RestriccionCheck::quitar('compras', 'compras_anulacion_check');

        Schema::table('compras', function (Blueprint $table) {
            $table->dropForeign('compras_corrige_foreign');
            $table->dropForeign('compras_operacion_anulacion_foreign');
            $table->dropUnique('compras_corrige_unique');
            $table->dropUnique('compras_operacion_anulacion_unique');
            $table->dropConstrainedForeignId('anulado_por');
            $table->dropColumn(['anulado_at', 'motivo_anulacion', 'operacion_anulacion_id', 'corrige_compra_id']);
        });
    }
};
