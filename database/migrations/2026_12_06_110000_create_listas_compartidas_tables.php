<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listas compartidas entre Cyclone y sus distribuidoras (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 6).
 * Solo copian productos y cantidades (y el precio, cuando comparte Cyclone): nunca crean ventas ni compras,
 * ni mueven stock ni dinero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas_compartidas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 12)->unique();
            $table->foreignId('empresa_origen_id')->constrained('empresas')->restrictOnDelete();
            // La única empresa que puede cargarla; null = cualquier contraparte válida (distribuidora activa).
            $table->foreignId('empresa_destino_id')->nullable()->constrained('empresas')->restrictOnDelete();
            $table->string('origen_tipo', 10); // compra (borrador), pedido, venta
            $table->unsignedBigInteger('origen_id')->nullable();
            // [{clave, nombre, cantidad, precio|null}], cantidades y precios como texto decimal. Sin ids internos.
            $table->json('lineas');
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('vence_en');
            $table->timestamps();

            $table->index(['empresa_origen_id', 'created_at'], 'listas_compartidas_origen_fecha_index');
        });

        Schema::create('lista_compartida_cargas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_id')->constrained('listas_compartidas')->restrictOnDelete();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pantalla', 10); // pedido, compra
            $table->timestamp('created_at')->useCurrent();

            $table->index(['lista_id', 'empresa_id'], 'lista_cargas_lista_empresa_index');
        });

        Schema::create('lista_compartida_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_distribuidora_id')->unique()->constrained('empresas')->restrictOnDelete();
            // Empresa Cyclone dueña del cliente: toda lectura filtra por ella.
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'cliente_id'], 'lista_clientes_empresa_cliente_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_compartida_clientes');
        Schema::dropIfExists('lista_compartida_cargas');
        Schema::dropIfExists('listas_compartidas');
    }
};
