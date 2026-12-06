<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motivo que escribe la distribuidora al rechazar una lista (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 3.5). Se borra
 * cuando Cyclone la corrige y la reenvía; el historial queda en la auditoría.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listas_compartidas', function (Blueprint $table) {
            $table->string('motivo_rechazo', 500)->nullable()->after('respondida_en');
        });
    }

    public function down(): void
    {
        Schema::table('listas_compartidas', function (Blueprint $table) {
            $table->dropColumn('motivo_rechazo');
        });
    }
};
