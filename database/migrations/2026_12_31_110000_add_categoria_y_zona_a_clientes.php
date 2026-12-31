<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Más datos del cliente (pedido del propietario, 31/12/2026): categoría comercial (App\Enums\CategoriaCliente) y
 * ubicación. La dirección ya existía. Todo es opcional: los clientes registrados quedan igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table): void {
            $table->string('categoria', 30)->nullable()->after('correo');
            $table->string('ciudad', 100)->nullable()->after('categoria');
            $table->string('municipio', 100)->nullable()->after('ciudad');
            $table->string('zona', 120)->nullable()->after('municipio');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table): void {
            $table->dropColumn(['categoria', 'ciudad', 'municipio', 'zona']);
        });
    }
};
