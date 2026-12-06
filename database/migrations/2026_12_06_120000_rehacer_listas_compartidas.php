<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listas compartidas V2 (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 5): la lista pasa a ser un pedido entre Cyclone y una
 * distribuidora, con estados y versión. Reemplaza las tablas de V1, que solo existieron en el servidor de pruebas:
 * se eliminan sus listas de prueba, los registros de carga y los clientes recordados.
 * Nada de esto mueve stock ni dinero: la venta y la compra se registran con sus acciones de siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('lista_compartida_clientes');
        Schema::dropIfExists('lista_compartida_cargas');
        Schema::dropIfExists('listas_compartidas');

        Schema::create('listas_compartidas', function (Blueprint $table) {
            $table->id();
            // Referencia legible y enlace de WhatsApp; ya no da acceso por sí mismo.
            $table->string('codigo', 12)->unique();
            $table->foreignId('empresa_cyclone_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('empresa_distribuidora_id')->constrained('empresas')->restrictOnDelete();
            $table->string('iniciada_por', 15); // distribuidora, cyclone
            $table->string('estado', 25); // pendiente_cyclone, pendiente_distribuidora, aceptada, rechazada
            $table->unsignedInteger('version')->default(1);
            // [{clave, nombre, cantidad, precio|null}], cantidades y precios como texto decimal. Sin ids internos.
            $table->json('lineas');
            // Nullable a propósito: en MySQL, el primer timestamp NOT NULL se reescribe solo en cada UPDATE.
            $table->timestamp('vence_en')->nullable();
            $table->foreignId('respondida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('respondida_en')->nullable();
            // Cotización de Cyclone creada al convertir (se reemplaza si se cancela) y compra de la distribuidora.
            $table->foreignId('pedido_id')->nullable()->unique()->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('compra_id')->nullable()->unique()->constrained('compras')->restrictOnDelete();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_cyclone_id', 'estado', 'updated_at'], 'listas_compartidas_cyclone_estado_index');
            $table->index(['empresa_distribuidora_id', 'estado', 'updated_at'], 'listas_compartidas_distribuidora_estado_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listas_compartidas');
        (require __DIR__.'/2026_12_06_110000_create_listas_compartidas_tables.php')->up();
    }
};
