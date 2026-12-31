<?php

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Catalogo\Actions\GuardarModelo;
use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Identidad\Actions\GuardarRol;
use App\Domain\Inventario\Actions\CorregirStockNegativo;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\Actions\RegistrarTraspaso;
use App\Domain\Inventario\Consultas\StockNegativo;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Domain\Tenancy\Actions\CambiarVenderSinStock;
use App\Domain\Ventas\Actions\ConfirmarVenta;
use App\Domain\Ventas\Actions\RegistrarDevolucion;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Domain\Ventas\VentaSinStock;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Empresa\Configuracion;
use App\Livewire\Empresa\RolFormulario;
use App\Livewire\Empresa\UsuarioFormulario;
use App\Livewire\Empresa\Usuarios;
use App\Livewire\Pedidos\Editor;
use App\Livewire\Ventas\Pos;
use App\Models\Auditoria;
use App\Models\Color;
use App\Models\Empresa;
use App\Models\GrupoTalla;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\OperacionInventario;
use App\Models\PagoVenta;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Talla;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Venta sin stock registrado (decisión del propietario, 29/12/2026): hace falta el interruptor de la empresa, que vale
 * para todos los que venden (31/12/2026), y confirmar el aviso. La Coca-Cola (Bs 12) no tiene stock; el Aceite (Bs 20) tiene 5 en Casa Matriz.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    $this->coca = productoDe($this->empresa, ['nombre' => 'Coca-Cola 2 L', 'codigo_barras' => '7770000000011', 'precio_consumidor' => '12.00', 'stock_minimo' => '0']);
    $this->aceite = productoDe($this->empresa, ['nombre' => 'Aceite 1 L', 'codigo_barras' => '7770000000028', 'precio_consumidor' => '20.00', 'stock_minimo' => '0']);
    $proveedor = new Proveedor(['nombre' => 'Distribuidora Oriente']);
    $proveedor->empresa_id = $this->empresa->id;
    $proveedor->save();
    $this->actingAs($this->admin);
    cargarStock($this->admin, $this->sucursal, $this->aceite, '5');
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '100.00');
});

function vssPermitir(Empresa $empresa, bool $permitir = true): void
{
    $empresa->forceFill(['vender_sin_stock' => $permitir])->save();
}

/**
 * Venta de POS por la acción del servidor, sin pasar por la pantalla.
 *
 * @param  array<int, string>  $cantidades  producto_id => cantidad
 * @param  list<int>  $aceptados
 */
function vssPos(User $actor, Sucursal $sucursal, array $cantidades, array $aceptados = [], ?string $clave = null, ?string $clavePago = null): Venta
{
    return app(VenderEnPos::class)->ejecutar($actor, [
        'sucursal_id' => $sucursal->id, 'cliente_id' => null,
        'lineas' => array_map(fn (int $id, string $cantidad): array => ['producto_id' => $id, 'cantidad' => $cantidad, 'tipo_precio' => 'consumidor',
            'descuento_tipo' => 'bs', 'descuento_valor' => '0'], array_keys($cantidades), array_values($cantidades)),
        'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => $clave ?? (string) Str::uuid(),
    ], ['metodo' => 'efectivo', 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null,
        'clave' => $clavePago ?? (string) Str::uuid()], sinStockAceptado: $aceptados);
}

/** Vende Coca-Cola sin stock para dejarla en negativo. */
function vssNegativo(string $cantidad = '2'): Venta
{
    vssPermitir(test()->empresa);

    return vssPos(test()->admin, test()->sucursal, [test()->coca->id => $cantidad], [test()->coca->id]);
}

/**
 * @param  callable(): mixed  $operacion
 */
function vssErrores(callable $operacion): string
{
    try {
        $operacion();
    } catch (ValidationException $e) {
        return implode(' | ', collect($e->errors())->flatten()->all());
    }

    return '';
}

function vssVendedor(): User
{
    return User::factory()->vendedor(test()->sucursal)->create(['caja_id' => test()->sucursal->cajaPrincipal()->id]);
}

test('off by default: nobody sells without stock, not even an administrator who accepts it', function () {
    expect($this->empresa->fresh()->vender_sin_stock)->toBeFalse()
        ->and(vssErrores(fn () => vssPos($this->admin, $this->sucursal, [$this->coca->id => '2'], [$this->coca->id])))
        ->toContain('No hay stock suficiente; no se guardó ningún cambio.')->toContain('Coca-Cola 2 L: stock disponible 0.')
        ->and(Venta::query()->count())->toBe(0)
        ->and(Pedido::query()->count())->toBe(0)
        ->and(MovimientoCaja::query()->count())->toBe(0)
        ->and(stockDe($this->sucursal, $this->coca))->toBe('0.000');

    Livewire::test(Pos::class)
        ->call('agregarProducto', $this->coca->id)
        ->assertSet('lineas', [])
        ->assertSee('No hay más existencias de Coca-Cola 2 L en esta sucursal.');
});

test('with the switch on, selling needs the acceptance of exactly those products', function () {
    vssPermitir($this->empresa);

    // Sin aceptar, o aceptando otro producto, el servidor rechaza aunque la pantalla lo permitiera.
    expect(vssErrores(fn () => vssPos($this->admin, $this->sucursal, [$this->coca->id => '2'])))->toContain('stock disponible 0')
        ->and(vssErrores(fn () => vssPos($this->admin, $this->sucursal, [$this->coca->id => '2', $this->aceite->id => '6'], [$this->coca->id])))
        ->toContain('Aceite 1 L: stock disponible 5')->not->toContain('Coca-Cola')
        ->and(Venta::query()->count())->toBe(0);

    $venta = vssPos($this->admin, $this->sucursal, [$this->coca->id => '2', $this->aceite->id => '1'], [$this->coca->id]);
    $movimiento = MovimientoStock::query()->where('producto_id', $this->coca->id)->sole();
    $auditoria = Auditoria::query()->where('accion', 'venta.confirmada')->sole();

    expect(stockDe($this->sucursal, $this->coca))->toBe('-2.000')
        ->and(stockDe($this->sucursal, $this->aceite))->toBe('4.000')
        ->and([(string) $movimiento->saldo_anterior, (string) $movimiento->cantidad, (string) $movimiento->saldo_posterior])->toBe(['0.000', '-2.000', '-2.000'])
        // El cobro y la caja no cambian: solo entra lo cobrado.
        ->and($venta->total)->toBe('44.00')
        ->and(PagoVenta::query()->pluck('monto')->all())->toBe(['44.00'])
        ->and(MovimientoCaja::query()->pluck('monto')->all())->toBe(['44.00'])
        // Queda quién la autorizó y con qué saldo quedó cada producto.
        ->and($auditoria->usuario_id)->toBe($this->admin->id)
        ->and($auditoria->despues['sin_stock'])->toBe([['producto_id' => $this->coca->id, 'producto' => 'Coca-Cola 2 L', 'saldo' => '-2.000']]);

    // Una venta normal no lleva esa marca.
    vssPos($this->admin, $this->sucursal, [$this->aceite->id => '1']);
    expect(Auditoria::query()->where('accion', 'venta.confirmada')->latest('id')->first()->despues)->not->toHaveKey('sin_stock');
});

test('repeating the same request returns the same sale and does not discount twice', function () {
    vssPermitir($this->empresa);
    [$clave, $clavePago] = [(string) Str::uuid(), (string) Str::uuid()];
    $primera = vssPos($this->admin, $this->sucursal, [$this->coca->id => '2'], [$this->coca->id], $clave, $clavePago);
    $segunda = vssPos($this->admin, $this->sucursal, [$this->coca->id => '2'], [$this->coca->id], $clave, $clavePago);

    expect($segunda->id)->toBe($primera->id)
        ->and(stockDe($this->sucursal, $this->coca))->toBe('-2.000')
        ->and(PagoVenta::query()->count())->toBe(1);
});

test('with the switch on every user who sells can do it, whether they existed before or are created later', function () {
    $antes = vssVendedor();
    expect($antes->tienePermiso(Permiso::VentasSinStock))->toBeFalse();
    $this->actingAs($antes);
    expect(vssErrores(fn () => vssPos($antes, $this->sucursal, [$this->coca->id => '1'], [$this->coca->id])))->toContain('stock disponible 0');

    $this->actingAs($this->admin);
    app(CambiarVenderSinStock::class)->ejecutar($this->admin, $this->empresa, true);
    Livewire::test(UsuarioFormulario::class)->set('name', 'Nueva Vendedora')->set('email', 'nueva@prueba.test')
        ->set('sucursal_id', (string) $this->sucursal->id)->set('caja_id', (string) $this->sucursal->cajaPrincipal()->id)
        ->set('password', 'clave-de-prueba-1')->set('password_confirmation', 'clave-de-prueba-1')
        ->call('guardar')->assertHasNoErrors();
    $nueva = User::query()->where('email', 'nueva@prueba.test')->sole();

    foreach ([$antes, $nueva] as $n => $vendedor) {
        expect($vendedor->tienePermiso(Permiso::VentasSinStock))->toBeTrue();
        $this->actingAs($vendedor);
        vssPos($vendedor, $this->sucursal, [$this->coca->id => '1'], [$this->coca->id]);
        expect(stockDe($this->sucursal, $this->coca))->toBe('-'.($n + 1).'.000');
    }

    // Apagarlo se lo quita a todos, también a quien lo tuviera guardado de antes.
    DB::table('usuario_permisos')->insert(['user_id' => $nueva->id, 'permiso' => 'ventas.sin_stock', 'created_at' => now()]);
    $this->actingAs($this->admin);
    app(CambiarVenderSinStock::class)->ejecutar($this->admin, $this->empresa, false);
    $this->actingAs($nueva);
    expect($antes->tienePermiso(Permiso::VentasSinStock))->toBeFalse()->and($nueva->tienePermiso(Permiso::VentasSinStock))->toBeFalse()
        ->and(vssErrores(fn () => vssPos($nueva, $this->sucursal, [$this->coca->id => '1'], [$this->coca->id])))->toContain('stock disponible −2');
});

test('the switch does not let anybody sell who could not, nor reaches another company', function () {
    vssPermitir($this->empresa);
    $rol = app(GuardarRol::class)->crear($this->admin, ['nombre' => 'Almacén', 'permisos' => ['inventario.historial']]);
    $almacen = User::factory()->conRol($rol, $this->sucursal)->create();
    expect($almacen->tienePermiso(Permiso::VentasSinStock))->toBeTrue()
        ->and($almacen->tienePermiso(Permiso::VentasVender))->toBeFalse()
        ->and(app(VentaSinStock::class)->permitida($almacen))->toBeFalse();
    $this->actingAs($almacen);
    expect(fn () => vssPos($almacen, $this->sucursal, [$this->coca->id => '1'], [$this->coca->id]))->toThrow(AuthorizationException::class);
    $this->get(route('pos'))->assertForbidden();

    [, $adminOtra] = empresaConAdministrador(['nombre' => 'Otra']);
    $this->actingAs($adminOtra);
    $vendedorOtra = User::factory()->vendedor(Sucursal::factory()->create(['empresa_id' => $adminOtra->empresa_id]))->create();
    expect($vendedorOtra->tienePermiso(Permiso::VentasSinStock))->toBeFalse()
        ->and(app(VentaSinStock::class)->permitida($adminOtra))->toBeFalse();
});

test('role and user forms show the permission following the switch, and it is never saved by hand', function () {
    $vendedor = vssVendedor();
    $rol = Rol::query()->findOrFail($vendedor->rol_id);
    $casilla = '/<input type="checkbox"\s+(checked\s+)?disabled\s+data-permiso="ventas\.sin_stock">/';
    $marcada = function (string $html) use ($casilla): bool {
        expect(preg_match($casilla, $html, $partes))->toBe(1);

        return trim($partes[1] ?? '') === 'checked';
    };
    $formularios = fn (): array => [Livewire::test(RolFormulario::class), Livewire::test(RolFormulario::class, ['rol' => $rol]),
        Livewire::test(UsuarioFormulario::class), Livewire::test(UsuarioFormulario::class, ['usuario' => $vendedor])];

    foreach ($formularios() as $formulario) {
        expect($marcada($formulario->html()))->toBeFalse();
        $formulario->assertSee('Se marca solo, para todos, al activar «Ventas sin stock» en Configuración.');
    }

    vssPermitir($this->empresa);

    foreach ($formularios() as $formulario) {
        expect($marcada($formulario->html()))->toBeTrue();
        $formulario->assertSee('Lo tienen todos porque «Ventas sin stock» está activa en Configuración.');
    }

    // Una petición manipulada no lo guarda, ni como rol ni como extra.
    app(GuardarRol::class)->crear($this->admin, ['nombre' => 'Manipulado', 'permisos' => ['ventas.vender', 'ventas.sin_stock']]);
    Livewire::test(UsuarioFormulario::class, ['usuario' => $vendedor])->set('permisos_extra', ['ventas.sin_stock'])
        ->assertSet('permisos_extra', [])->call('guardar')->assertHasNoErrors();
    expect(DB::table('rol_permisos')->where('permiso', 'ventas.sin_stock')->exists())->toBeFalse()
        ->and(DB::table('usuario_permisos')->where('permiso', 'ventas.sin_stock')->exists())->toBeFalse();

    // Lo guardado antes de este cambio no figura como extra en la lista.
    DB::table('usuario_permisos')->insert(['user_id' => $vendedor->id, 'permiso' => 'ventas.sin_stock', 'created_at' => now()]);
    Livewire::test(Usuarios::class)->assertSee($vendedor->name)->assertDontSeeHtml('data-test="extras-'.$vendedor->id.'"');
});

test('the POS shows one notice for the whole sale and sells after accepting it', function () {
    vssPermitir($this->empresa);
    $pantalla = Livewire::test(Pos::class)
        ->call('agregarDesdeBuscador', '7770000000011')
        ->call('sumar', 0, 1)
        ->assertSet('lineas.0.cantidad', '2')
        ->call('agregarProducto', $this->aceite->id)
        ->set('lineas.1.cantidad', '6')
        ->assertDontSee('stock insuficiente en esta sucursal')
        ->call('confirmar')
        ->assertHasNoErrors()
        ->assertSee('Vas a vender sin stock registrado')
        ->assertSee('hay 0 · vendes 2 · quedará en −2')
        ->assertSee('hay 5 · vendes 6 · quedará en −1')
        ->assertCount('productosSinStock', 2);
    expect(Venta::query()->count())->toBe(0);

    // Cancelar no vende ni pierde el carrito; F4 (confirmar otra vez) vuelve a avisar, no acepta.
    $pantalla->call('cerrarAvisoSinStock')->assertDontSee('Vas a vender sin stock registrado')->assertCount('lineas', 2)
        ->call('confirmar')->call('confirmar')->assertCount('productosSinStock', 2);
    expect(Venta::query()->count())->toBe(0);

    $pantalla->call('confirmar', true, true)->assertHasNoErrors()->assertSet('lineas', [])->assertSet('productosSinStock', []);
    expect(Venta::query()->sole()->total)->toBe('144.00')
        ->and(stockDe($this->sucursal, $this->coca))->toBe('-2.000')
        ->and(stockDe($this->sucursal, $this->aceite))->toBe('-1.000');
});

test('the POS never accepts what the notice did not show', function () {
    vssPermitir($this->empresa);

    // Aceptar sin haber visto el aviso no vende: lo muestra.
    $pantalla = Livewire::test(Pos::class)
        ->call('agregarProducto', $this->coca->id)
        ->call('confirmar', true, true)
        ->assertCount('productosSinStock', 1);
    expect(Venta::query()->count())->toBe(0);

    // Mientras decidía, otra venta agotó el Aceite: el aviso se repite con los dos productos.
    $pantalla->call('cerrarAvisoSinStock')->call('agregarProducto', $this->aceite->id)->call('confirmar')->assertCount('productosSinStock', 1);
    vssPos($this->admin, $this->sucursal, [$this->aceite->id => '5']);
    $pantalla->call('confirmar', true, true)->assertCount('productosSinStock', 2);
    expect(Venta::query()->count())->toBe(1);

    $pantalla->call('confirmar', true, true)->assertHasNoErrors();
    expect(Venta::query()->count())->toBe(2)->and(stockDe($this->sucursal, $this->aceite))->toBe('-1.000');

    // La lista del aviso no se puede escribir desde el navegador.
    expect(fn () => Livewire::test(Pos::class)->set('productosSinStock', [['id' => $this->coca->id]]))->toThrow(Exception::class);
});

test('a sale with enough stock is confirmed without any notice', function () {
    vssPermitir($this->empresa);

    Livewire::test(Pos::class)->call('agregarProducto', $this->aceite->id)->call('confirmar')
        ->assertHasNoErrors()->assertSet('productosSinStock', [])->assertDispatched('venta-finalizada');
    expect(stockDe($this->sucursal, $this->aceite))->toBe('4.000');
});

test('an order shows the notice inside its confirmation', function () {
    vssPermitir($this->empresa);
    // Dos líneas del mismo producto: el aviso suma.
    $pedido = crearPedido($this->admin, $this->sucursal, [
        ['producto_id' => $this->coca->id, 'cantidad' => '2'],
        ['producto_id' => $this->coca->id, 'cantidad' => '1', 'descuento_valor' => '1'],
    ], ['pago_metodo' => 'electronico']);

    Livewire::test(Editor::class, ['pedido' => $pedido])
        ->call('revisar')
        ->assertSet('confirmando', true)
        ->assertSee('Vas a vender sin stock registrado')
        ->assertSee('hay 0 · vendes 3 · quedará en −3')
        ->assertSee('Sí, vender')
        ->call('confirmar')
        ->assertHasNoErrors()->assertRedirect();

    expect(stockDe($this->sucursal, $this->coca))->toBe('-3.000')->and(Venta::query()->count())->toBe(1);
});

test('an order without the switch is rejected as before', function () {
    $pedido = crearPedido($this->admin, $this->sucursal, [['producto_id' => $this->coca->id, 'cantidad' => '2']], ['pago_metodo' => 'electronico']);

    Livewire::test(Editor::class, ['pedido' => $pedido])->call('revisar')
        ->assertDontSee('Vas a vender sin stock registrado')->assertSee('Confirmar venta')
        ->call('confirmar')->assertHasErrors('lineas');
    expect(vssErrores(fn () => app(ConfirmarVenta::class)->ejecutar($this->admin, $pedido, ['metodo' => 'electronico', 'en_cuotas' => false,
        'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null, 'clave' => (string) Str::uuid()], sinStockAceptado: [$this->coca->id])))
        ->toContain('stock disponible 0')
        ->and($pedido->fresh()->estado->value)->toBe('pendiente');
});

// Con su propia casilla sí se puede: VenderSinStockLotesTest.
test('products tracked by batch are not sold without stock with this switch alone', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Farmacia, [Capacidad::LotesVencimientos]);
    $jarabe = productoDe($this->empresa, ['nombre' => 'Jarabe', 'precio_consumidor' => '30.00', 'controla_vencimiento' => true]);
    vssPermitir($this->empresa);

    expect(vssErrores(fn () => vssPos($this->admin, $this->sucursal, [$jarabe->id => '1'], [$jarabe->id])))->toContain('Jarabe')
        ->and(stockDe($this->sucursal, $jarabe))->toBe('0.000');
    Livewire::test(Pos::class)->call('agregarProducto', $jarabe->id)->assertSet('lineas', [])
        ->call('agregarProducto', $this->coca->id)->assertCount('lineas', 1);
});

test('a purchase, a transfer or a return over a negative balance is always accepted', function () {
    $venta = vssNegativo('5');
    $comprar = fn (string $cantidad) => app(RegistrarCompra::class)->ejecutar($this->admin, [
        'sucursal_id' => $this->sucursal->id, 'proveedor_id' => Proveedor::query()->value('id'), 'referencia' => null,
        'lineas' => [$this->coca->id => ['cantidad' => $cantidad, 'costo' => '8']], 'metodo' => 'efectivo', 'efectivo' => null,
        'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);

    // Aunque no alcance a cubrir el faltante: −5 + 1 = −4.
    $comprar('1');
    expect(stockDe($this->sucursal, $this->coca))->toBe('-4.000');

    app(RegistrarDevolucion::class)->ejecutar($this->admin, $venta, [
        'lineas' => [DB::table('venta_items')->where('venta_id', $venta->id)->value('id') => ['cantidad' => '1', 'reingresa' => true]],
        'motivo' => 'Cambio de opinión', 'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    expect(stockDe($this->sucursal, $this->coca))->toBe('-3.000');

    cargarStock($this->admin, $this->norte, $this->coca, '10');
    app(RegistrarTraspaso::class)->ejecutar($this->admin, ['sucursal_id' => $this->norte->id, 'sucursal_destino_id' => $this->sucursal->id,
        'nota' => 'Reposición', 'lineas' => [$this->coca->id => '1'], 'clave' => (string) Str::uuid()]);
    expect(stockDe($this->sucursal, $this->coca))->toBe('-2.000')->and(stockDe($this->norte, $this->coca))->toBe('9.000');

    // El ejemplo del propietario: −2 y llega la compra de 24.
    $comprar('24');
    expect(stockDe($this->sucursal, $this->coca))->toBe('22.000');
});

test('manual outputs and transfers still need stock', function () {
    vssNegativo();
    $salida = fn () => app(RegistrarAjuste::class)->ejecutar($this->admin, ['tipo' => 'salida', 'motivo' => 'merma', 'sucursal_id' => $this->sucursal->id,
        'nota' => 'Prueba', 'lineas' => [$this->coca->id => '1'], 'clave' => (string) Str::uuid()]);
    $traspaso = fn () => app(RegistrarTraspaso::class)->ejecutar($this->admin, ['sucursal_id' => $this->sucursal->id, 'sucursal_destino_id' => $this->norte->id,
        'nota' => 'Prueba', 'lineas' => [$this->coca->id => '1'], 'clave' => (string) Str::uuid()]);

    expect(vssErrores($salida))->toContain('stock disponible −2')
        ->and(vssErrores($traspaso))->toContain('stock disponible −2')
        ->and(stockDe($this->sucursal, $this->coca))->toBe('-2.000');
});

test('the products list filters, exports and labels negative stock', function () {
    vssNegativo();

    Livewire::test(Productos::class)->set('sucursal', (string) $this->sucursal->id)->set('filtroStock', 'negativo')
        ->assertSee('Coca-Cola 2 L')->assertDontSee('Aceite 1 L')->assertSee('Stock negativo')->assertSeeHtml('data-test="corregir-stock-'.$this->coca->id.'"');
    $csv = $this->get(route('productos.exportar', ['sucursal' => $this->sucursal->id, 'stock' => 'negativo']))->streamedContent();
    expect($csv)->toContain('Coca-Cola 2 L')->toContain('-2.000')->toContain('Stock negativo')->not->toContain('Aceite 1 L');

    // En la otra sucursal no hay nada que corregir.
    Livewire::test(Productos::class)->set('sucursal', (string) $this->norte->id)->set('filtroStock', 'negativo')->assertDontSee('Coca-Cola 2 L');
});

test('writing the real count registers the calculated adjustment', function () {
    vssNegativo();
    $pantalla = Livewire::test(Productos::class)
        ->call('corregirStock', $this->coca->id, $this->sucursal->id)
        ->assertSee('¿Cuántos hay de verdad?')
        ->set('contado', '5')
        ->assertSee('Se registrará un ajuste de +7.')
        ->call('guardarCorreccion')
        ->assertHasNoErrors()->assertSet('corregirProductoId', null);

    $operacion = OperacionInventario::query()->where('tipo', 'ajuste')->sole();
    expect(stockDe($this->sucursal, $this->coca))->toBe('5.000')
        ->and($operacion->nota)->toBe('Conteo físico')
        ->and((string) MovimientoStock::query()->where('operacion_id', $operacion->id)->sole()->cantidad)->toBe('7.000');

    // Ya no es negativo: la ventana no se abre.
    $pantalla->call('corregirStock', $this->coca->id, $this->sucursal->id)->assertSet('corregirProductoId', null);
});

test('the count is rejected if it is invalid or the balance moved, and a retry does not add twice', function () {
    vssNegativo();
    $pantalla = Livewire::test(Productos::class)->call('corregirStock', $this->coca->id, $this->sucursal->id);
    $pantalla->set('contado', '-1')->call('guardarCorreccion')->assertHasErrors('contado');
    $pantalla->set('contado', '')->call('guardarCorreccion')->assertHasErrors('contado');

    vssPos($this->admin, $this->sucursal, [$this->coca->id => '1'], [$this->coca->id]);
    $pantalla->set('contado', '4')->call('guardarCorreccion')->assertHasErrors('contado')->assertSee('ahora es −3')
        ->call('guardarCorreccion')->assertHasNoErrors();
    expect(stockDe($this->sucursal, $this->coca))->toBe('4.000');

    vssPos($this->admin, $this->sucursal, [$this->coca->id => '6'], [$this->coca->id]);
    $datos = ['sucursal_id' => $this->sucursal->id, 'producto_id' => $this->coca->id, 'saldo_visto' => '-2.000', 'contado' => '0', 'nota' => 'Conteo', 'clave' => (string) Str::uuid()];
    $primera = app(CorregirStockNegativo::class)->ejecutar($this->admin, $datos);
    expect(app(CorregirStockNegativo::class)->ejecutar($this->admin, $datos)->id)->toBe($primera->id)
        ->and(stockDe($this->sucursal, $this->coca))->toBe('0.000');
});

test('only who registers adjustments corrects the count and sees the notice on Inicio', function () {
    guiaTerminada($this->empresa);
    vssNegativo();
    $this->get(route('dashboard'))->assertOk()->assertSee('1 producto con stock negativo')
        ->assertSee('stock=negativo', false);

    $vendedor = vssVendedor();
    $this->actingAs($vendedor);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('con stock negativo');
    Livewire::test(Productos::class)->call('corregirStock', $this->coca->id, $this->sucursal->id)->assertForbidden();
    expect(fn () => app(CorregirStockNegativo::class)->ejecutar($vendedor, ['sucursal_id' => $this->sucursal->id, 'producto_id' => $this->coca->id,
        'saldo_visto' => '-2.000', 'contado' => '5', 'nota' => 'x', 'clave' => (string) Str::uuid()]))->toThrow(AuthorizationException::class);
});

test('companies are isolated: the switch, the notice and the correction only reach their own', function () {
    vssNegativo();
    [$otra, $adminOtra] = [Empresa::factory()->create(), null];
    $adminOtra = User::factory()->administrador($otra)->create();
    $sucursalOtra = Sucursal::withoutGlobalScopes()->where('empresa_id', $otra->id)->first() ?? Sucursal::factory()->make(['empresa_id' => $otra->id, 'nombre' => 'Otra']);

    $this->actingAs($adminOtra);
    $sucursalOtra->save();
    expect($otra->fresh()->vender_sin_stock)->toBeFalse()
        ->and(StockNegativo::porSucursal($otra->id))->toBe([])
        ->and(StockNegativo::porSucursal($this->empresa->id))->toBe([['sucursal_id' => $this->sucursal->id, 'sucursal' => 'Casa Matriz', 'productos' => 1]])
        ->and(fn () => app(CambiarVenderSinStock::class)->ejecutar($adminOtra, $this->empresa, false))->toThrow(AuthorizationException::class);
    Livewire::test(Productos::class)->call('corregirStock', $this->coca->id, $this->sucursal->id)->assertSet('corregirProductoId', null);
    expect(vssErrores(fn () => app(CorregirStockNegativo::class)->ejecutar($adminOtra, ['sucursal_id' => $this->sucursal->id, 'producto_id' => $this->coca->id,
        'saldo_visto' => '-2.000', 'contado' => '5', 'nota' => 'x', 'clave' => (string) Str::uuid()])))->toContain('Selecciona una sucursal activa de tu empresa.')
        ->and($this->empresa->fresh()->vender_sin_stock)->toBeTrue()
        ->and(stockDe($this->sucursal, $this->coca))->toBe('-2.000');
});

test('the administrator changes the switch in Configuración and it is audited once', function () {
    Livewire::test(Configuracion::class)->assertSee('Permitir vender sin stock registrado')
        ->call('cambiarVenderSinStock', true)->assertHasNoErrors()
        ->call('cambiarVenderSinStock', true); // doble clic: no lo apaga ni lo audita otra vez
    expect($this->empresa->fresh()->vender_sin_stock)->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'empresa.vender_sin_stock')->sole()->despues)->toBe(['vender_sin_stock' => true]);

    $vendedor = vssVendedor();
    $this->actingAs($vendedor);
    expect(fn () => app(CambiarVenderSinStock::class)->ejecutar($vendedor, $this->empresa, false))->toThrow(AuthorizationException::class);
});

test('a product with negative stock cannot start being tracked by batch until it is corrected', function () {
    vssNegativo();
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Farmacia, [Capacidad::LotesVencimientos]);
    $marcar = fn () => app(GuardarProducto::class)->actualizar($this->admin, $this->coca->fresh(), [
        'nombre' => 'Coca-Cola 2 L', 'tipo_venta' => $this->coca->tipo_venta, 'unidad_medida_id' => $this->coca->unidad_medida_id,
        'precio_consumidor' => '12.00', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => true,
    ]);

    expect(vssErrores($marcar))->toContain('Hay productos con stock negativo: Coca-Cola 2 L.')
        ->and($this->coca->fresh()->controla_vencimiento)->toBeFalse();
    Livewire::test(Productos::class)->call('marcarConLote')->assertHasNoErrors()->assertSee('Hay productos con stock negativo');

    cargarStock($this->admin, $this->sucursal, $this->coca, '3');
    $marcar();
    expect($this->coca->fresh()->controla_vencimiento)->toBeTrue()
        ->and((string) DB::table('stock_lotes')->where('producto_id', $this->coca->id)->value('cantidad'))->toBe('1.000');
});

test('reactivating batches with a negative product explains what to fix instead of failing', function () {
    $this->coca->forceFill(['controla_vencimiento' => true])->save();
    vssNegativo(); // con la función apagada, la marca no cuenta y se vende como cualquiera

    expect(vssErrores(fn () => app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Farmacia, [Capacidad::LotesVencimientos])))
        ->toContain('Hay productos con stock negativo: Coca-Cola 2 L.')
        ->and($this->empresa->fresh()->tieneCapacidad(Capacidad::LotesVencimientos))->toBeFalse();
});

test('the size and colour selector offers combinations without stock only to who can sell them', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Ropa, [Capacidad::Variantes]);
    $grupo = GrupoTalla::query()->where('nombre', 'Letras')->sole();
    $modelo = app(GuardarModelo::class)->crear($this->admin, [
        'nombre' => 'Polera', 'categoria_id' => null, 'unidad_medida_id' => $this->coca->unidad_medida_id, 'sku_base' => 'POL', 'descripcion' => null,
        'precio_consumidor' => '50', 'precio_minorista' => null, 'precio_mayorista' => null, 'stock_minimo' => '0', 'grupo_talla_id' => $grupo->id,
        'tallas' => Talla::query()->where('grupo_talla_id', $grupo->id)->whereIn('nombre', ['S', 'M'])->pluck('id')->all(),
        'colores' => Color::query()->where('nombre', 'Negro')->pluck('id')->all(), 'combinaciones' => [],
    ]);
    $variante = Producto::query()->where('modelo_id', $modelo->id)->firstOrFail();

    Livewire::test(Pos::class)->call('abrirSelector', $modelo->id)->call('elegirVariante', $variante->id)->assertSet('lineas', []);
    vssPermitir($this->empresa);
    Livewire::test(Pos::class)->call('abrirSelector', $modelo->id)->call('elegirVariante', $variante->id)->assertSet('lineas.0.id', $variante->id);
});

test('the database still protects the minimum, the coherence of each movement and the batches', function () {
    $venta = vssNegativo();
    $movimiento = MovimientoStock::query()->where('operacion_id', $venta->operacion_inventario_id)->sole();

    expect(fn () => DB::table('stock_niveles')->where('producto_id', $this->coca->id)->update(['stock_minimo' => '-1']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('movimientos_stock')->where('id', $movimiento->id)->update(['saldo_posterior' => '9']))->toThrow(QueryException::class);
});
