<?php

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Enums\Capacidad;
use App\Enums\EstadoPedido;
use App\Enums\ModoFacturacion;
use App\Enums\Rubro;
use App\Livewire\Ventas\Pos;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\PagoVenta;
use App\Models\Pedido;
use App\Models\SiatConfiguracion;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Punto de venta (pos.html): guarda y confirma en un paso con las acciones de Pedidos y ventas.
 * Producto de prueba: consumidor Bs 20, minorista Bs 18, mayorista Bs 15; 20 unidades en Casa Matriz.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->producto = productoDe($this->empresa, ['nombre' => 'Aceite 1L', 'codigo_barras' => '7771234500012',
        'precio_consumidor' => '20.00', 'precio_minorista' => '18.00', 'precio_mayorista' => '15.00']);
    $this->actingAs($this->admin);
    cargarStock($this->admin, $this->sucursal, $this->producto, '20');
    $this->cliente = new Cliente(['nombre' => 'Carlos Mendoza', 'documento' => '4455667']);
    $this->cliente->save();
    $caja = $this->sucursal->cajaPrincipal();
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $caja, '100.00');
});

/**
 * @param  array<string, mixed>  $pago
 * @param  array<string, mixed>  $extra
 */
function venderEnPos(User $actor, Sucursal $sucursal, array $lineas, array $pago, array $extra = []): Venta
{
    return app(VenderEnPos::class)->ejecutar($actor, $extra + [
        'sucursal_id' => $sucursal->id, 'cliente_id' => null,
        'lineas' => array_map(fn (array $l) => $l + ['tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => '0'], $lineas),
        'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => (string) Str::uuid(),
    ], $pago + ['metodo' => 'efectivo', 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null,
        'electronico' => null, 'clave' => (string) Str::uuid()]);
}

test('the POS screen sells by scanning, charges once and starts a new empty sale', function () {
    $pantalla = Livewire::test(Pos::class)
        ->assertSee('Aceite 1L')
        ->call('agregarDesdeBuscador', '7771234500012')
        ->call('agregarDesdeBuscador', '7771234500012')
        ->assertSet('lineas.0.cantidad', '2')
        ->assertSee('Bs 40,00')
        ->set('recibido', '50')
        ->assertSee('Bs 10,00');   // cambio
    $clave = $pantalla->get('clave');

    $pantalla->call('confirmar')->assertHasNoErrors();

    $venta = Venta::query()->sole();
    expect($venta->total)->toBe('40.00')
        ->and($venta->saldo_pendiente)->toBe('0.00')
        ->and($venta->pedido->estado)->toBe(EstadoPedido::Vendido)
        ->and(stockDe($this->sucursal, $this->producto))->toBe('18.000')
        ->and(MovimientoCaja::query()->pluck('monto', 'metodo')->all())->toBe(['efectivo' => '40.00']);
    $pantalla->assertSet('lineas', [])
        ->assertSet('ultimaVentaId', $venta->id)
        ->assertSee($venta->codigo())
        ->assertDispatched('venta-finalizada')
        ->assertSeeHtml('target="_blank"');
    expect($pantalla->get('clave'))->not->toBe($clave);
});

test('the shown price list and discount are the ones stored', function () {
    Livewire::test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->call('sumar', 0, 1)
        ->call('sumar', 0, 1)
        ->set('lineas.0.tipo_precio', 'mayorista')
        ->set('descuento_global_tipo', 'pct')
        ->set('descuento_global_valor', '10')
        ->assertSee('Bs 40,50')   // 3 × 15 = 45 − 10 %
        ->call('elegirMetodo', 'electronico')
        ->call('confirmar')
        ->assertHasNoErrors();

    $venta = Venta::query()->sole();
    expect($venta->total)->toBe('40.50')
        ->and($venta->descuento_global)->toBe('4.50')
        ->and(DB::table('venta_items')->value('precio_unitario'))->toBe('15.00')
        ->and(MovimientoCaja::query()->pluck('monto', 'metodo')->all())->toBe(['electronico' => '40.50']);
});

test('cash received below the charge blocks the sale without touching stock or cash', function () {
    Livewire::test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->set('recibido', '15')
        ->assertSee('Faltan Bs 5,00 para cubrir el cobro.')
        ->call('confirmar')
        ->assertHasErrors('recibido');

    expect(Venta::query()->count())->toBe(0)
        ->and(Pedido::query()->count())->toBe(0)
        ->and(stockDe($this->sucursal, $this->producto))->toBe('20.000');
});

test('the catalog never adds more than the branch stock', function () {
    $pantalla = Livewire::test(Pos::class)->call('agregarProducto', $this->producto->id)->set('lineas.0.cantidad', '20');

    $pantalla->call('agregarProducto', $this->producto->id)
        ->assertSet('lineas.0.cantidad', '20')
        ->assertSee('No hay más existencias de Aceite 1L en esta sucursal.')
        ->call('sumar', 0, 1)
        ->assertSet('lineas.0.cantidad', '20')
        ->set('lineas.0.cantidad', '21')
        ->assertSee('Aceite 1L: stock insuficiente en esta sucursal.');
});

test('regression: credit Bs 200 with initial Bs 50 records 50 now and leaves 150 pending', function () {
    $venta = venderEnPos($this->admin, $this->sucursal, [['producto_id' => $this->producto->id, 'cantidad' => '10']],
        ['metodo' => 'mixto', 'en_cuotas' => true, 'cuota_inicial' => '50', 'efectivo' => '20', 'electronico' => '30'],
        ['cliente_id' => $this->cliente->id]);

    expect($venta->total)->toBe('200.00')
        ->and($venta->cobrado_inicial)->toBe('50.00')
        ->and($venta->saldo_pendiente)->toBe('150.00')
        ->and(PagoVenta::query()->count())->toBe(1)
        ->and((string) MovimientoCaja::query()->sum('monto'))->toBe('50.00');
});

test('a credit sale from the screen requires an identified customer', function () {
    $pantalla = Livewire::test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->call('alternarCredito')
        ->assertSee('Para vender a crédito identifica al cliente.')
        ->call('confirmar')
        ->assertHasErrors('cliente_id');

    expect(Pedido::query()->count())->toBe(0);

    $pantalla->call('seleccionarCliente', $this->cliente->id)->call('confirmar')->assertHasNoErrors();
    expect(Venta::query()->sole()->saldo_pendiente)->toBe('20.00')
        ->and(PagoVenta::query()->count())->toBe(0);
});

test('a failed sale leaves no pending order behind (atomic)', function (array $lineas, array $pago) {
    expect(fn () => venderEnPos($this->admin, $this->sucursal, $lineas, $pago))->toThrow(ValidationException::class);

    expect(Pedido::query()->count())->toBe(0)
        ->and(Venta::query()->count())->toBe(0)
        ->and(MovimientoCaja::query()->count())->toBe(0)
        ->and(MovimientoStock::query()->where('cantidad', '<', 0)->count())->toBe(0)
        ->and(stockDe($this->sucursal, $this->producto))->toBe('20.000');
})->with([
    'más que el stock' => fn () => [[['producto_id' => $this->producto->id, 'cantidad' => '21']], ['metodo' => 'efectivo']],
    'mixto que no suma el total' => fn () => [[['producto_id' => $this->producto->id, 'cantidad' => '10']], ['metodo' => 'mixto', 'efectivo' => '80', 'electronico' => '100']],
    'sin productos' => fn () => [[], ['metodo' => 'efectivo']],
]);

test('regression: repeating the same request (double click or retry) creates one sale, payment and stock exit', function () {
    $claves = ['clave' => (string) Str::uuid()];
    $pago = ['metodo' => 'efectivo', 'clave' => (string) Str::uuid()];
    $lineas = [['producto_id' => $this->producto->id, 'cantidad' => '5']];

    $primera = venderEnPos($this->admin, $this->sucursal, $lineas, $pago, $claves);
    $segunda = venderEnPos($this->admin, $this->sucursal, $lineas, $pago, $claves);

    expect($segunda->id)->toBe($primera->id)
        ->and(Pedido::query()->count())->toBe(1)
        ->and(Venta::query()->count())->toBe(1)
        ->and(PagoVenta::query()->count())->toBe(1)
        ->and(MovimientoCaja::query()->count())->toBe(1)
        ->and(stockDe($this->sucursal, $this->producto))->toBe('15.000');
});

test('a seller always sells at the assigned branch, even if the request says otherwise', function () {
    $otra = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    cargarStock($this->admin, $otra, $this->producto, '5');
    $vendedor = User::factory()->vendedor($this->sucursal)->create();
    $this->actingAs($vendedor);

    Livewire::test(Pos::class)
        ->assertSet('sucursal_id', (string) $this->sucursal->id)
        ->set('sucursal_id', (string) $otra->id)
        ->assertSet('sucursal_id', (string) $this->sucursal->id);

    $venta = venderEnPos($vendedor, $otra, [['producto_id' => $this->producto->id, 'cantidad' => '1']], ['metodo' => 'efectivo']);

    expect($venta->sucursal_id)->toBe($this->sucursal->id)
        ->and($venta->vendedor_id)->toBe($vendedor->id)
        ->and(stockDe($otra, $this->producto))->toBe('5.000')
        ->and(stockDe($this->sucursal, $this->producto))->toBe('19.000');
});

test('regression: companies A and B never see or sell each other products in the POS', function () {
    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    $productoB = productoDe($empresaB, ['nombre' => 'Producto secreto B']);
    $this->actingAs($this->admin);

    Livewire::test(Pos::class)
        ->assertSee('Aceite 1L')
        ->assertDontSee('Producto secreto B')
        ->call('agregarProducto', $productoB->id)
        ->assertSet('lineas', []);

    expect(fn () => venderEnPos($this->admin, $this->sucursal, [['producto_id' => $productoB->id, 'cantidad' => '1']], ['metodo' => 'efectivo']))
        ->toThrow(ValidationException::class);
    expect(DB::table('stock_niveles')->where('producto_id', $productoB->id)->count())->toBe(0)
        ->and(Pedido::query()->count())->toBe(0);
});

test('the POS is accessible and the sidebar can be collapsed from next to the logo', function () {
    $vendedor = User::factory()->vendedor($this->sucursal)->create();

    $this->actingAs($vendedor)->get(route('pos'))
        ->assertOk()
        ->assertDontSee('Ventas POS')
        ->assertSee('data-sidebar-toggle', false)
        ->assertSee('Punto de venta');
});

test('the POS dispatches pos-producto-agregado event when adding or incrementing products', function () {
    Livewire::test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->assertDispatched('pos-producto-agregado')
        ->call('sumar', 0, 1)
        ->assertDispatched('pos-producto-agregado');
});

test('the POS finishes sale with venta-finalizada and displays roll print button', function () {
    $pantalla = Livewire::test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->set('pago_metodo', 'efectivo')
        ->set('recibido', '20.00')
        ->call('confirmar')
        ->assertDispatched('venta-finalizada')
        ->assertSee('Última venta')
        ->assertSee('Imprimir')
        ->assertSee('Ver venta');

    $ultimaVenta = Venta::query()->latest('id')->first();
    expect($ultimaVenta)->not->toBeNull();

    // Comprobar que la vista normal de pedidos tiene el botón para rollo y columnas estándar
    $this->get(route('pedidos.imprimir', $ultimaVenta->pedido_id))
        ->assertOk()
        ->assertSee('Rollo')
        ->assertSee('CANTIDAD')
        ->assertSee('DESCRIPCIÓN')
        ->assertSee('CÓDIGO')
        ->assertSee('PRECIO')
        ->assertSee('DESCUENTO')
        ->assertSee('SUBTOTAL');

    // Comprobar que en formato rollo tiene las columnas abreviadas
    $this->get(route('pedidos.imprimir', ['pedido' => $ultimaVenta->pedido_id, 'formato' => 'rollo']))
        ->assertOk()
        ->assertSee('Media página')
        ->assertSee('C.')
        ->assertSee('DESCRIPCIÓN')
        ->assertSee('PRECIO')
        ->assertSee('DESC.')
        ->assertSee('SUBTOTAL')
        ->assertDontSee('CÓDIGO');
});

test('the POS displays SIAT invoice checkbox above confirm button when SIAT is enabled in manual mode', function () {
    $this->empresa->forceFill(['siat_habilitado' => true])->save();
    $configuracion = new SiatConfiguracion([
        'empresa_id' => $this->empresa->id,
        'nit' => 1023456029,
        'razon_social' => 'Empresa Test',
        'modo' => ModoFacturacion::Manual,
    ]);
    $configuracion->save();

    Livewire::actingAs($this->admin)
        ->test(Pos::class)
        ->call('agregarProducto', $this->producto->id)
        ->assertSee('Emitir factura SIAT')
        ->assertDontSeeHtml('id="tipo_documento"')
        ->assertSet('emitirFactura', false)
        ->set('emitirFactura', true)
        ->assertSet('emitirFactura', true)
        ->assertDontSeeHtml('id="tipo_documento"'); // Solo muestra el check
});

test('el catálogo marca los productos que ya están en la venta con su cantidad', function () {
    $otro = productoDe($this->empresa, ['nombre' => 'Arroz 1kg', 'precio_consumidor' => '8.00']);
    cargarStock($this->admin, $this->sucursal, $otro, '20');
    $marca = 'data-test="pos-agregado-'.$this->producto->id.'"';

    $pos = Livewire::test(Pos::class)
        ->assertDontSeeHtml('data-test="pos-agregado-')
        ->call('agregarProducto', $this->producto->id)
        ->assertSeeHtml($marca)
        ->assertSee('Agregado: 1')
        ->call('agregarProducto', $this->producto->id)
        ->assertSee('Agregado: 2')
        // El producto que no se agregó sigue sin marca.
        ->assertDontSeeHtml('data-test="pos-agregado-'.$otro->id.'"')
        // La marca sigue la cantidad escrita en el carrito.
        ->set('lineas.0.cantidad', '7')
        ->assertSee('Agregado: 7');

    // Cada venta abierta marca lo suyo: la nueva empieza sin marcas y la anterior las conserva.
    $primera = $pos->get('ventaActiva');
    $pos->call('nuevaVenta')->assertDontSeeHtml($marca)
        ->call('cambiarVenta', $primera)->assertSeeHtml($marca)->assertSee('Agregado: 7')
        ->call('quitarIndice', 0)->assertDontSeeHtml($marca);
});

/** Productos de los filtros del POS: a granel (litros y gramos), envasados, por pieza y de otra empresa. */
function catalogoConGranel(): array
{
    $unidad = function (string $nombre, string $abreviatura, bool $decimales): UnidadMedida {
        $u = new UnidadMedida(['nombre' => $nombre, 'abreviatura' => $abreviatura, 'admite_decimales' => $decimales, 'unidad_medida_sin' => 57]);
        $u->empresa_id = test()->empresa->id;
        $u->save();

        return $u;
    };
    $litro = $unidad('Litro', 'L', true)->id;
    $gramo = $unidad('Gramo', 'g', false)->id;
    $categoria = Categoria::query()->create(['nombre' => 'Limpieza']);
    $granel = productoDe(test()->empresa, ['nombre' => 'Suavizante floral', 'unidad_medida_id' => $litro, 'tipo_venta' => 'medida', 'categoria_id' => $categoria->id]);

    return [
        'granel' => $granel,
        'gramos' => productoDe(test()->empresa, ['nombre' => 'Orégano suelto', 'unidad_medida_id' => $gramo]),
        'envasado' => productoDe(test()->empresa, ['nombre' => 'Lavandina', 'unidad_medida_id' => $litro, 'contenido' => '2', 'categoria_id' => $categoria->id]),
        'presentacion' => productoDe(test()->empresa, ['nombre' => 'Suavizante en bolsa', 'unidad_medida_id' => $litro, 'granel_id' => $granel->id, 'granel_por_unidad' => '1']),
        'pieza' => productoDe(test()->empresa, ['nombre' => 'Escoba']),
        'categoria' => $categoria,
    ];
}

test('the POS filters what is sold in bulk and what is packaged, with or without a category', function (bool $conVariantes) {
    if ($conVariantes) {
        app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Ropa, [Capacidad::Variantes]);
    }

    $catalogo = catalogoConGranel();
    $nombres = fn ($pantalla): array => collect($pantalla->viewData('productos'))->map(fn ($p): string => $p->nombre)->sort()->values()->all();

    $pantalla = Livewire::test(Pos::class)->assertSeeHtml('data-test="pos-granel"')->assertSeeHtml('data-test="pos-envasado"');
    expect($nombres($pantalla))->toHaveCount(6);

    $pantalla->call('filtrarPresentacion', 'granel');
    expect($nombres($pantalla))->toBe(['Orégano suelto', 'Suavizante floral']);

    $pantalla->call('filtrarPresentacion', 'envasado');
    expect($nombres($pantalla))->toBe(['Lavandina 2 L', 'Suavizante en bolsa']);

    $pantalla->call('filtrarCategoria', $catalogo['categoria']->id);
    expect($nombres($pantalla))->toBe(['Lavandina 2 L']);

    // Tocarlo otra vez lo quita y deja la categoría; «Todos» quita todo; un valor inventado no filtra.
    $pantalla->call('filtrarPresentacion', 'envasado');
    expect($nombres($pantalla))->toBe(['Lavandina 2 L', 'Suavizante floral']);
    $pantalla->call('filtrarPresentacion', 'granel')->call('filtrarCategoria')->assertSet('presentacion', null);
    expect($nombres($pantalla))->toHaveCount(6);
    $pantalla->call('filtrarPresentacion', 'inventado')->assertSet('presentacion', null);
})->with(['catálogo normal' => false, 'tallas y colores' => true]);

test('the POS filters low stock of the branch and combines it with the other filters', function (bool $conVariantes) {
    if ($conVariantes) {
        app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Ropa, [Capacidad::Variantes]);
    }

    $catalogo = catalogoConGranel();
    // Aceite: 20, mínimo 0 → normal. Escoba: 3 con mínimo 5 → bajo. Lavandina: 9 con mínimo 5 → normal. El resto, sin stock.
    $catalogo['pieza']->forceFill(['stock_minimo' => '5'])->save();
    $catalogo['envasado']->forceFill(['stock_minimo' => '5'])->save();
    cargarStock($this->admin, $this->sucursal, $catalogo['pieza'], '3');
    cargarStock($this->admin, $this->sucursal, $catalogo['envasado'], '9');
    $nombres = fn ($pantalla): array => collect($pantalla->viewData('productos'))->map(fn ($p): string => $p->nombre)->sort()->values()->all();

    $pantalla = Livewire::test(Pos::class)->call('alternarStockBajo')->assertSet('stockBajo', true);
    expect($nombres($pantalla))->toBe(['Escoba', 'Orégano suelto', 'Suavizante en bolsa', 'Suavizante floral']);

    $pantalla->call('filtrarPresentacion', 'granel');
    expect($nombres($pantalla))->toBe(['Orégano suelto', 'Suavizante floral']);

    $pantalla->call('filtrarCategoria')->assertSet('stockBajo', false);
    expect($nombres($pantalla))->toHaveCount(6);
})->with(['catálogo normal' => false, 'tallas y colores' => true]);

test('the POS hides the bulk filters when the company sells nothing in bulk, even if another one does', function () {
    [$otra, $adminOtra] = empresaConAdministrador();
    $this->actingAs($adminOtra);
    $kilo = new UnidadMedida(['nombre' => 'Kilogramo', 'abreviatura' => 'kg', 'admite_decimales' => true, 'unidad_medida_sin' => 22]);
    $kilo->empresa_id = $otra->id;
    $kilo->save();
    productoDe($otra, ['nombre' => 'Arroz suelto', 'unidad_medida_id' => $kilo->id, 'tipo_venta' => 'medida']);

    $this->actingAs($this->admin);
    Livewire::test(Pos::class)->assertSeeHtml('data-test="pos-stock-bajo"')
        ->assertDontSeeHtml('data-test="pos-granel"')->assertDontSee('Arroz suelto')
        ->call('filtrarPresentacion', 'granel')->assertDontSee('Arroz suelto')->assertSee('quita los filtros');
});
