<?php

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Inventario\Actions\CorregirStockNegativo;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\Actions\RegistrarTraspaso;
use App\Domain\Inventario\Consultas\StockNegativo;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Domain\Tenancy\Actions\CambiarVenderSinStock;
use App\Domain\Tenancy\Actions\CambiarVenderSinStockLotes;
use App\Domain\Ventas\Actions\RegistrarDevolucion;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Livewire\Catalogo\ProductoFormulario;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Empresa\Configuracion;
use App\Livewire\Inventario\TrazabilidadLote;
use App\Livewire\Pedidos\Editor;
use App\Livewire\Ventas\Pos;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\Lote;
use App\Models\MovimientoCaja;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Vender sin stock también los productos con lote y vencimiento (decisión del propietario, 31/12/2026): casilla aparte y
 * apagada, lo que falta queda «Sin lote» y, si hay vencidas en la sucursal, el aviso lo dice sin bloquear. El Perfume
 * (Bs 50) se lleva por lote y no tiene stock; la Escoba (Bs 10) no lleva lote y tampoco tiene.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    $this->actingAs($this->admin);
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::LotesVencimientos]);
    $this->empresa->refresh();
    $this->perfume = productoDe($this->empresa, ['nombre' => 'Perfume', 'precio_consumidor' => '50.00', 'stock_minimo' => '0', 'controla_vencimiento' => true]);
    $this->escoba = productoDe($this->empresa, ['nombre' => 'Escoba', 'precio_consumidor' => '10.00', 'stock_minimo' => '0']);
    $proveedor = new Proveedor(['nombre' => 'Distribuidora Oriente']);
    $proveedor->empresa_id = $this->empresa->id;
    $proveedor->save();
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '100.00');
});

function vslPermitir(bool $lotes = true): void
{
    test()->empresa->forceFill(['vender_sin_stock' => true, 'vender_sin_stock_lotes' => $lotes])->save();
}

/** Ingresa unidades del Perfume con su lote; vencido = la fecha del lote ya pasó. */
function vslComprar(string $cantidad, string $lote, bool $vencido = false, ?Sucursal $sucursal = null): void
{
    app(RegistrarCompra::class)->ejecutar(test()->admin, [
        'sucursal_id' => ($sucursal ?? test()->sucursal)->id, 'proveedor_id' => Proveedor::query()->value('id'), 'referencia' => null,
        'lineas' => [['producto_id' => test()->perfume->id, 'cantidad' => $cantidad, 'costo' => '20', 'lote' => $lote, 'vencimiento' => '31/12/2029']],
        'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);

    if ($vencido) {
        DB::table('lotes')->where('numero', $lote)->update(['vencimiento' => '2026-01-31']);
    }
}

/**
 * Venta de POS por la acción del servidor, sin pasar por la pantalla. Sin $aceptados, acepta el Perfume.
 *
 * @param  list<int>|null  $aceptados
 */
function vslVender(string $cantidad, ?array $aceptados = null, ?User $actor = null, ?string $clave = null, ?string $clavePago = null): Venta
{
    return app(VenderEnPos::class)->ejecutar($actor ?? test()->admin, [
        'sucursal_id' => test()->sucursal->id, 'cliente_id' => null,
        'lineas' => [['producto_id' => test()->perfume->id, 'cantidad' => $cantidad, 'tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => '0']],
        'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => $clave ?? (string) Str::uuid(),
    ], ['metodo' => 'efectivo', 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null,
        'clave' => $clavePago ?? (string) Str::uuid()], sinStockAceptado: $aceptados ?? [test()->perfume->id]);
}

/**
 * Saldo por lote del Perfume: número (o «sin lote») => cantidad, solo los distintos de cero.
 *
 * @return array<string, string>
 */
function vslLotes(?Sucursal $sucursal = null): array
{
    return DB::table('stock_lotes as sl')->join('lotes as l', 'l.id', '=', 'sl.lote_id')
        ->where('sl.producto_id', test()->perfume->id)->where('sl.sucursal_id', ($sucursal ?? test()->sucursal)->id)->where('sl.cantidad', '<>', 0)->orderBy('l.id')
        ->get(['l.numero', 'sl.cantidad'])->mapWithKeys(fn ($f): array => [$f->numero ?? 'sin lote' => (string) $f->cantidad])->all();
}

/** El total es la suma de los lotes, ningún lote con número baja de cero y cada libro cuadra con su saldo. */
function vslCuadra(): void
{
    foreach (DB::table('stock_niveles')->where('producto_id', test()->perfume->id)->get() as $nivel) {
        $suma = fn (string $tabla): string => (string) DB::table($tabla)->where('producto_id', $nivel->producto_id)->where('sucursal_id', $nivel->sucursal_id)->sum('cantidad');
        expect(bccomp($suma('stock_lotes'), (string) $nivel->cantidad, 3))->toBe(0)
            ->and(bccomp($suma('movimientos_stock_lotes'), (string) $nivel->cantidad, 3))->toBe(0)
            ->and(bccomp($suma('movimientos_stock'), (string) $nivel->cantidad, 3))->toBe(0);
    }

    expect(DB::table('stock_lotes as sl')->join('lotes as l', 'l.id', '=', 'sl.lote_id')->where('l.es_regularizacion', false)->where('sl.cantidad', '<', 0)->count())->toBe(0);
}

/**
 * @param  callable(): mixed  $operacion
 */
function vslErrores(callable $operacion): string
{
    try {
        $operacion();
    } catch (ValidationException $e) {
        return implode(' | ', collect($e->errors())->flatten()->all());
    }

    return '';
}

/**
 * @param  array<string, string>  $extra
 */
function vslCorregir(string $visto, string $contado, array $extra = []): OperacionInventario
{
    return app(CorregirStockNegativo::class)->ejecutar(test()->admin, $extra + [
        'sucursal_id' => test()->sucursal->id, 'producto_id' => test()->perfume->id, 'saldo_visto' => $visto, 'contado' => $contado,
        'nota' => 'Conteo físico', 'clave' => (string) Str::uuid(),
    ]);
}

test('it is off by default: only the general switch does not let products with lots be sold without stock', function () {
    expect($this->empresa->fresh()->vender_sin_stock_lotes)->toBeFalse();
    vslPermitir(lotes: false);

    expect(vslErrores(fn () => vslVender('1')))->toContain('Perfume: stock disponible 0.')
        ->and(Venta::query()->count())->toBe(0)->and(vslLotes())->toBe([]);
    Livewire::test(Pos::class)->call('agregarProducto', $this->perfume->id)->assertSet('lineas', [])
        ->call('agregarProducto', $this->escoba->id)->assertCount('lineas', 1);
});

test('its own switch depends on the general one, is audited once and is turned off with it', function () {
    Livewire::test(Configuracion::class)->assertSee('También los productos con lote y vencimiento')->assertSee('Primero activa «Permitir vender sin stock registrado».')
        ->call('cambiarVenderSinStockLotes', true)->assertHasErrors('vender_sin_stock_lotes');
    expect($this->empresa->fresh()->vender_sin_stock_lotes)->toBeFalse();

    Livewire::test(Configuracion::class)->call('cambiarVenderSinStock', true)->assertDontSee('Primero activa «Permitir vender sin stock registrado».')
        ->call('cambiarVenderSinStockLotes', true)->call('cambiarVenderSinStockLotes', true)->assertHasNoErrors();
    expect($this->empresa->fresh())->vender_sin_stock->toBeTrue()->vender_sin_stock_lotes->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'empresa.vender_sin_stock_lotes')->sole()->despues)->toBe(['vender_sin_stock_lotes' => true]);

    // Apagar el general apaga este: volver a encender el general no lo activa sin querer.
    app(CambiarVenderSinStock::class)->ejecutar($this->admin, $this->empresa, false);
    expect(Auditoria::query()->where('accion', 'empresa.vender_sin_stock')->latest('id')->first()->despues)->toBe(['vender_sin_stock' => false, 'vender_sin_stock_lotes' => false]);
    app(CambiarVenderSinStock::class)->ejecutar($this->admin, $this->empresa, true);
    expect($this->empresa->fresh())->vender_sin_stock->toBeTrue()->vender_sin_stock_lotes->toBeFalse();

    $vendedor = User::factory()->vendedor($this->sucursal)->create();
    expect(fn () => app(CambiarVenderSinStockLotes::class)->ejecutar($vendedor, $this->empresa, true))->toThrow(AuthorizationException::class);

    // Sin «Lotes y vencimientos» la casilla no tiene sentido y no se muestra.
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [], confirmacionLotes: CambiarFuncionesEmpresa::CONFIRMAR_LOTES);
    Livewire::test(Configuracion::class)->assertSee('Permitir vender sin stock registrado')->assertDontSee('También los productos con lote y vencimiento');
});

test('the example of the owner: 0 in the system, 3 sold and 20 purchased leave 17', function () {
    vslPermitir();
    $venta = vslVender('3');

    expect(vslLotes())->toBe(['sin lote' => '-3.000'])->and(stockDe($this->sucursal, $this->perfume))->toBe('-3.000')
        ->and($venta->total)->toBe('150.00')->and((string) MovimientoCaja::query()->sum('monto'))->toBe('150.00')
        ->and(Auditoria::query()->where('accion', 'venta.confirmada')->sole()->despues['sin_stock'])
        ->toBe([['producto_id' => $this->perfume->id, 'producto' => 'Perfume', 'saldo' => '-3.000']]);
    vslCuadra();

    Livewire::test(TrazabilidadLote::class, ['lote' => Lote::query()->where('es_regularizacion', true)->sole()])
        ->assertSee('Stock negativo')->assertSee('Salió sin stock registrado')->assertDontSee('por regularizar');
    // La ficha muestra lo que falta: la suma de sus lotes es el stock de la sucursal.
    Livewire::test(ProductoFormulario::class, ['producto' => $this->perfume])->assertSee('Sin lote (regularización)')->assertSee('−3');

    vslComprar('20', 'P-1');
    expect(vslLotes())->toBe(['P-1' => '17.000'])->and(stockDe($this->sucursal, $this->perfume))->toBe('17.000');
    vslCuadra();
    Livewire::test(TrazabilidadLote::class, ['lote' => Lote::query()->where('numero', 'P-1')->sole()])->assertSee('Cubre lo que ya había salido sin stock registrado');
});

test('what is in force leaves first and only the rest stays without lot', function () {
    vslPermitir();
    vslComprar('2', 'P-1');
    vslVender('5');

    expect(vslLotes())->toBe(['sin lote' => '-3.000']);
    vslCuadra();

    // Con stock suficiente no cambia nada: sale del lote, sin aviso.
    vslComprar('10', 'P-2');
    vslVender('4', []);
    expect(vslLotes())->toBe(['P-2' => '3.000']);
    vslCuadra();
});

test('expired units are never discounted: the notice says so, the sale goes on and the audit keeps it', function () {
    vslPermitir();
    vslComprar('5', 'V-1', vencido: true);

    $pantalla = Livewire::test(Pos::class)->call('agregarProducto', $this->perfume->id)->assertCount('lineas', 1)
        ->set('lineas.0.cantidad', '3')->call('confirmar')
        ->assertSee('Vas a vender sin stock registrado')->assertSee('hay 0 · vendes 3 · quedará en −3')
        ->assertSee('Hay 5 en lotes vencidos en esta sucursal. Revisa la fecha del producto antes de entregarlo.')->assertSee('lo que falta queda «Sin lote»');
    expect(Venta::query()->count())->toBe(0);

    $pantalla->call('confirmar', true, true)->assertHasNoErrors()->assertSet('lineas', [])->assertSet('productosSinStock', []);
    expect(vslLotes())->toBe(['V-1' => '5.000', 'sin lote' => '-3.000'])->and(stockDe($this->sucursal, $this->perfume))->toBe('2.000')
        ->and(Auditoria::query()->where('accion', 'venta.confirmada')->sole()->despues['sin_stock'])
        ->toBe([['producto_id' => $this->perfume->id, 'producto' => 'Perfume', 'saldo' => '-3.000', 'vencidas' => '5.000']]);
    vslCuadra();

    // Las vencidas siguen ahí y se dan de baja como siempre.
    app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'salida', 'motivo' => 'vencido', 'sucursal_id' => $this->sucursal->id, 'nota' => 'Baja', 'clave' => (string) Str::uuid(),
        'lineas' => [['producto_id' => $this->perfume->id, 'cantidad' => '5', 'lote_id' => Lote::query()->where('numero', 'V-1')->value('id')]],
    ]);
    expect(vslLotes())->toBe(['sin lote' => '-3.000']);
    vslCuadra();
});

test('if units expire while the notice is open, it asks again showing them', function () {
    vslPermitir();
    vslComprar('2', 'P-1');
    $pantalla = Livewire::test(Pos::class)->call('agregarProducto', $this->perfume->id)->set('lineas.0.cantidad', '3')
        ->call('confirmar')->assertCount('productosSinStock', 1)->assertDontSee('en lotes vencidos');
    DB::table('lotes')->where('numero', 'P-1')->update(['vencimiento' => '2026-01-31']);

    $pantalla->call('confirmar', true, true)->assertSee('Hay 2 en lotes vencidos en esta sucursal.');
    expect(Venta::query()->count())->toBe(0);
    $pantalla->call('confirmar', true, true)->assertSet('productosSinStock', []);
    expect(vslLotes())->toBe(['P-1' => '2.000', 'sin lote' => '-3.000']);
});

test('it needs the acceptance and the permission, and repeating the request sells once', function () {
    vslPermitir();
    expect(vslErrores(fn () => vslVender('1', [])))->toContain('Perfume: stock disponible 0.')
        ->and(vslErrores(fn () => vslVender('1', [$this->escoba->id])))->toContain('Perfume: stock disponible 0.');

    $vendedor = User::factory()->vendedor($this->sucursal)->create(['caja_id' => $this->sucursal->cajaPrincipal()->id]);
    $this->actingAs($vendedor);
    expect(vslErrores(fn () => vslVender('1', actor: $vendedor)))->toContain('Perfume: stock disponible 0.')->and(Venta::query()->count())->toBe(0);

    $vendedor = darExtras($vendedor, Permiso::VentasSinStock);
    $this->actingAs($vendedor);
    [$clave, $clavePago] = [(string) Str::uuid(), (string) Str::uuid()];
    $venta = vslVender('1', actor: $vendedor, clave: $clave, clavePago: $clavePago);
    expect(vslVender('1', actor: $vendedor, clave: $clave, clavePago: $clavePago)->id)->toBe($venta->id)
        ->and(vslLotes())->toBe(['sin lote' => '-1.000'])->and(Venta::query()->count())->toBe(1);
    vslCuadra();
});

test('an order shows the same notice inside its confirmation', function () {
    vslPermitir();
    vslComprar('4', 'V-1', vencido: true);
    $pedido = crearPedido($this->admin, $this->sucursal, [['producto_id' => $this->perfume->id, 'cantidad' => '2']], ['pago_metodo' => 'electronico']);

    Livewire::test(Editor::class, ['pedido' => $pedido])->call('revisar')
        ->assertSee('Vas a vender sin stock registrado')->assertSee('Hay 4 en lotes vencidos en esta sucursal.')
        ->call('confirmar')->assertHasNoErrors()->assertRedirect();
    expect(vslLotes())->toBe(['V-1' => '4.000', 'sin lote' => '-2.000']);
    vslCuadra();
});

test('a return and a transfer cover what was missing; transfers and outputs of what is missing stay blocked', function () {
    vslPermitir();
    $venta = vslVender('5');
    app(RegistrarDevolucion::class)->ejecutar($this->admin, $venta, [
        'lineas' => [DB::table('venta_items')->where('venta_id', $venta->id)->value('id') => ['cantidad' => '1', 'reingresa' => true]],
        'motivo' => 'Cambio de opinión', 'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    expect(vslLotes())->toBe(['sin lote' => '-4.000']);

    vslComprar('6', 'N-1', sucursal: $this->norte);
    $traspasar = fn (Sucursal $de, Sucursal $a, string $cantidad) => app(RegistrarTraspaso::class)->ejecutar($this->admin, [
        'sucursal_id' => $de->id, 'sucursal_destino_id' => $a->id, 'nota' => 'Reposición', 'lineas' => [$this->perfume->id => $cantidad], 'clave' => (string) Str::uuid(),
    ]);
    expect(vslErrores(fn () => $traspasar($this->sucursal, $this->norte, '1')))->toContain('No hay stock suficiente')
        ->and(vslErrores(fn () => app(RegistrarAjuste::class)->ejecutar($this->admin, ['tipo' => 'salida', 'motivo' => 'merma', 'sucursal_id' => $this->sucursal->id,
            'nota' => 'Prueba', 'lineas' => [$this->perfume->id => '1'], 'clave' => (string) Str::uuid()])))->toContain('No hay stock suficiente');

    $traspasar($this->norte, $this->sucursal, '5');
    expect(vslLotes())->toBe(['N-1' => '1.000'])->and(vslLotes($this->norte))->toBe(['N-1' => '1.000']);
    vslCuadra();
});

test('at the inventory, counting 17 asks for their lot and counting 0 does not', function () {
    vslPermitir();
    vslVender('3');
    $pantalla = Livewire::test(Productos::class)->set('sucursal', (string) $this->sucursal->id)->set('filtroStock', 'negativo')
        ->assertSee('Perfume')->assertDontSee('Escoba')->assertSee('Sin lote: −3')
        ->call('corregirStock', $this->perfume->id, $this->sucursal->id)->assertDontSee('en lotes vencidos')
        ->set('contado', '17')->assertSee('N.º de lote')->assertSee('Se registrará un ajuste de +20')
        ->call('guardarCorreccion')->assertHasErrors('lineas')
        ->set('loteConteo', 'P-9')->set('vencimientoConteo', '12/2029')->call('guardarCorreccion')->assertHasNoErrors();
    expect(vslLotes())->toBe(['P-9' => '17.000']);
    vslCuadra();
    $pantalla->assertDontSee('Perfume');

    vslVender('19');
    expect(vslLotes())->toBe(['sin lote' => '-2.000']);
    vslCorregir('-2.000', '0');
    expect(vslLotes())->toBe([])->and(stockDe($this->sucursal, $this->perfume))->toBe('0.000');
    vslCuadra();
});

test('what is missing is also listed and corrected when expired units keep the total positive', function () {
    vslPermitir();
    guiaTerminada($this->empresa);
    vslComprar('5', 'V-1', vencido: true);
    vslVender('3');
    expect(stockDe($this->sucursal, $this->perfume))->toBe('2.000')
        ->and(StockNegativo::porSucursal($this->empresa->id))->toBe([['sucursal_id' => $this->sucursal->id, 'sucursal' => 'Casa Matriz', 'productos' => 1]]);
    $this->get(route('dashboard'))->assertOk()->assertSee('1 producto con stock negativo');
    $csv = $this->get(route('productos.exportar', ['sucursal' => $this->sucursal->id, 'stock' => 'negativo']))->streamedContent();
    expect($csv)->toContain('Perfume')->toContain('Stock negativo')->not->toContain('Escoba');

    Livewire::test(Productos::class)->set('sucursal', (string) $this->sucursal->id)->set('filtroStock', 'negativo')
        ->assertSee('Perfume')->assertSee('Stock negativo')->assertSee('Sin lote: −3')->assertSeeHtml('data-test="corregir-stock-'.$this->perfume->id.'"')
        ->call('corregirStock', $this->perfume->id, $this->sucursal->id)
        ->assertSee('Hay 5 en lotes vencidos y faltan 3 «Sin lote».')
        ->set('contado', '5')->assertDontSee('N.º de lote')->assertSee('Se registrará un ajuste de +3')
        ->set('contado', '9')->assertSee('N.º de lote')
        ->set('contado', '4')->assertDontSee('Se registrará un ajuste')->call('guardarCorreccion')->assertHasErrors('contado')
        ->set('contado', '9')->set('loteConteo', 'P-3')->set('vencimientoConteo', '31/12/2029')->call('guardarCorreccion')->assertHasNoErrors();
    expect(vslLotes())->toBe(['V-1' => '5.000', 'P-3' => '4.000'])->and(StockNegativo::porSucursal($this->empresa->id))->toBe([])
        ->and(vslErrores(fn () => vslCorregir('9.000', '9')))->toContain('ya no tiene stock negativo');
    vslCuadra();
});

test('companies are isolated: neither the switch nor the lots of one reach another', function () {
    vslPermitir();
    vslVender('3');
    $otra = Empresa::factory()->create();
    $adminOtra = User::factory()->administrador($otra)->create();
    $this->actingAs($adminOtra);
    $sucursalOtra = Sucursal::factory()->create(['empresa_id' => $otra->id, 'nombre' => 'Otra']);

    expect($otra->fresh()->vender_sin_stock_lotes)->toBeFalse()
        ->and(fn () => app(CambiarVenderSinStockLotes::class)->ejecutar($adminOtra, $this->empresa, false))->toThrow(AuthorizationException::class)
        ->and(StockNegativo::porSucursal($otra->id))->toBe([])
        ->and(StockNegativo::sinLote($otra->id, $this->sucursal->id, $this->perfume->id))->toBe('0');
    Livewire::test(Productos::class)->call('corregirStock', $this->perfume->id, $this->sucursal->id)->assertSet('corregirProductoId', null)
        ->set('sucursal', (string) $sucursalOtra->id)->set('filtroStock', 'negativo')->assertDontSee('Perfume');
    expect($this->empresa->fresh()->vender_sin_stock_lotes)->toBeTrue()->and(Producto::withoutGlobalScopes()->find($this->perfume->id)->nombre)->toBe('Perfume');
});
