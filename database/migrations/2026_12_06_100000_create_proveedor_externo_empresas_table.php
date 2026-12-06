<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresa de MoziStock que ES un proveedor externo (hoy: Cyclone). Con una fila aquí, el catálogo de las
 * distribuidoras sale de los productos de esa empresa (driver «mozistock») y no de la API del sistema anterior.
 * Una sola empresa por proveedor y un solo proveedor por empresa (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 4.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedor_externo_empresas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_externo_id')->unique()->constrained('proveedores_externos')->restrictOnDelete();
            $table->foreignId('empresa_id')->unique()->constrained('empresas')->restrictOnDelete();
            $table->foreignId('marcado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_externo_empresas');
    }
};
