<?php

use App\Domain\Catalogo\Actions\ConfirmarImportacionProductos;
use App\Domain\Catalogo\Actions\PrepararCargaRapida;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Enums\Capacidad;
use App\Enums\Rubro;
use App\Livewire\Catalogo\CargaRapidaProductos;
use App\Livewire\Catalogo\ImportarProductos;
use App\Models\ImportacionProducto;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * @param  list<array{0: string, 1?: string, 2?: string, 3?: string}>  $filas  nombre, precio, stock, código de barras
 * @return list<array{nombre: string, precio: string, stock: string, codigo: string}>
 */
function filasCargaRapida(array $filas, int $total = 20): array
{
    $resultado = array_map(fn (array $fila) => ['nombre' => $fila[0], 'precio' => $fila[1] ?? '', 'stock' => $fila[2] ?? '', 'codigo' => $fila[3] ?? ''], $filas);

    return array_pad($resultado, $total, ['nombre' => '', 'precio' => '', 'stock' => '', 'codigo' => '']);
}

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();

    foreach (UnidadMedida::BASE as $base) {
        $unidad = new UnidadMedida($base);
        $unidad->empresa_id = $this->empresa->id;
        $unidad->save();
    }

    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Central']);
    $this->actingAs($this->admin);
});

test('a new business types name, price and stock and saves everything in one click as initial stock', function () {
    $filas = filasCargaRapida([
        ['Coca-Cola 2 L', '13,50', '24', '7790895000997'],
        ['Pan molde', '12'],
    ]);
    // Una fila vacía en medio no se guarda y no corre la numeración.
    $filas[3] = ['nombre' => 'Arroz 1 kg', 'precio' => '9.80', 'stock' => '10', 'codigo' => ''];

    Livewire::test(CargaRapidaProductos::class)
        ->assertSee('Carga rápida')
        ->assertDontSee('Sucursal del stock')
        ->set('filas', $filas)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Productos guardados')
        ->assertSee('Stock inicial cargado en Central')
        ->assertSee('Ir a vender')
        // El resultado lista lo guardado, en el orden de la tabla.
        ->assertSeeHtml('data-test="carga-rapida-guardados"')
        ->assertSeeInOrder(['Coca-Cola 2 L', Decimal::bs('13.50'), '24', 'Pan molde', Decimal::bs('12'), 'Sin stock', 'Arroz 1 kg', Decimal::bs('9.80'), '10']);

    $productos = Producto::query()->get()->keyBy('nombre');
    $unidad = UnidadMedida::query()->where('nombre', 'Unidad')->value('id');
    expect($productos)->toHaveCount(3)
        ->and($productos['Coca-Cola 2 L']->precio_consumidor)->toBe('13.50')
        ->and($productos['Coca-Cola 2 L']->codigo_barras)->toBe('7790895000997')
        ->and($productos['Arroz 1 kg']->precio_consumidor)->toBe('9.80')
        ->and($productos->every(fn (Producto $p) => $p->unidad_medida_id === $unidad && $p->controla_stock && $p->activo))->toBeTrue()
        ->and($productos['Arroz 1 kg']->importacion_fila)->toBe(4);

    expect(DB::table('stock_niveles')->where('sucursal_id', $this->sucursal->id)->pluck('cantidad', 'producto_id')->all())->toEqual([
        $productos['Coca-Cola 2 L']->id => '24.000',
        $productos['Arroz 1 kg']->id => '10.000',
    ]);

    // Es «Inventario inicial»: no es una compra, no toca caja ni cuentas por pagar.
    $operacion = OperacionInventario::query()->sole();
    $importacion = ImportacionProducto::query()->sole();
    expect($operacion->motivo)->toBe('inventario_inicial')
        ->and($operacion->sucursal_id)->toBe($this->sucursal->id)
        ->and($operacion->nota)->toBe("Importación de productos n.º {$importacion->id} (Carga rápida)")
        ->and($importacion->estado)->toBe(ImportacionProducto::COMPLETADA)
        ->and(DB::table('compras')->count())->toBe(0)
        ->and(DB::table('movimientos_caja')->count())->toBe(0)
        ->and(DB::table('cuentas_pagar')->count())->toBe(0);
});

test('rows with errors are marked with the same row number and nothing is saved until they are fixed', function () {
    $pantalla = Livewire::test(CargaRapidaProductos::class)
        ->set('filas', filasCargaRapida([
            ['Agua 2 L', '6', '1,5', '111'],
            ['Galletas', ''],
            ['Leche', '7', '', '111'],
        ]))
        ->call('guardar')
        ->assertHasErrors('filas')
        ->assertSee('Corrige las 3 filas marcadas en rojo')
        ->assertSee('Precio consumidor es obligatorio.')
        ->assertSee('El stock 1,5 no es válido')
        ->assertSee('El código de barras 111 ya aparece en la fila 1.');

    expect(Producto::query()->count())->toBe(0)
        ->and(array_keys($pantalla->get('observaciones')))->toBe([0, 1, 2]);

    $pantalla->set('filas.0.stock', '2')->set('filas.1.precio', '4,50')->set('filas.2.codigo', '222')
        ->call('guardar')->assertHasNoErrors()->assertSee('Productos guardados');

    expect(Producto::query()->count())->toBe(3)
        // Cada revisión crea una importación nueva y cancela la anterior: solo una quedó completada.
        ->and(ImportacionProducto::query()->where('estado', ImportacionProducto::COMPLETADA)->count())->toBe(1)
        ->and(ImportacionProducto::query()->where('estado', ImportacionProducto::CANCELADA)->count())->toBe(1)
        ->and(DB::table('importacion_producto_filas')->count())->toBe(3);
});

test('warnings are shown first and a second click without changes saves; a barcode that already exists is skipped', function () {
    productoDe($this->empresa, ['nombre' => 'Fideo 400 g', 'codigo_barras' => '999']);

    $pantalla = Livewire::test(CargaRapidaProductos::class)
        ->set('filas', filasCargaRapida([
            ['Fideo 400 g', '8'],
            ['Fideo especial', '9', '', '999'],
            ['Azúcar 1 kg', '7', '5'],
        ]))
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Revisa los avisos de las filas marcadas')
        ->assertSee('Ya tienes un producto con este nombre')
        ->assertSee('1 fila tiene un código de barras que ya existe y no se guardará.');

    expect(Producto::query()->count())->toBe(1);

    // Cambiar algo vuelve a revisar: todavía hay avisos, así que no guarda.
    $pantalla->set('filas.2.precio', '7,50')->call('guardar')->assertSee('Revisa los avisos de las filas marcadas');
    expect(Producto::query()->count())->toBe(1);

    $pantalla->call('guardar')->assertHasNoErrors()->assertSee('Productos guardados');
    expect(Producto::query()->count())->toBe(3)
        ->and(Producto::query()->where('codigo_barras', '999')->count())->toBe(1)
        ->and(Producto::query()->where('nombre', 'Azúcar 1 kg')->value('precio_consumidor'))->toBe('7.50');

    // Pulsar otra vez (doble clic o reintento) no crea nada más.
    $pantalla->call('guardar');
    expect(Producto::query()->count())->toBe(3)
        ->and(OperacionInventario::query()->count())->toBe(1);
});

test('with several branches the stock branch must be chosen; without stock it is not needed', function () {
    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);

    $pantalla = Livewire::test(CargaRapidaProductos::class)
        ->assertSee('Sucursal del stock')
        ->set('filas', filasCargaRapida([['Jabón', '5', '12']]))
        ->call('guardar')
        ->assertHasErrors('sucursal_id');
    expect(Producto::query()->count())->toBe(0);

    $pantalla->set('sucursal_id', (string) $norte->id)->call('guardar')->assertHasNoErrors();
    expect(DB::table('stock_niveles')->where('sucursal_id', $norte->id)->value('cantidad'))->toBe('12.000')
        ->and(DB::table('stock_niveles')->where('sucursal_id', $this->sucursal->id)->exists())->toBeFalse();

    Livewire::test(CargaRapidaProductos::class)->set('filas', filasCargaRapida([['Detergente', '15']]))
        ->call('guardar')->assertHasNoErrors()->assertSee('Productos guardados');
    expect(Producto::query()->count())->toBe(2);
});

test('an empty table, too many rows and another company branch are rejected', function () {
    Livewire::test(CargaRapidaProductos::class)->call('guardar')->assertHasErrors('filas')->assertSee('Escribe al menos un producto.');

    $muchas = filasCargaRapida([], PrepararCargaRapida::MAX_FILAS + 1);
    $muchas[PrepararCargaRapida::MAX_FILAS] = ['nombre' => 'Fila 201', 'precio' => '1', 'stock' => '', 'codigo' => ''];
    expect(fn () => app(PrepararCargaRapida::class)->crear($this->admin, $muchas, null))->toThrow(ValidationException::class);

    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    $sucursalB = Sucursal::factory()->create(['empresa_id' => $empresaB->id]);
    $this->actingAs($this->admin);
    Sucursal::factory()->create(['empresa_id' => $this->empresa->id]);

    Livewire::test(CargaRapidaProductos::class)
        ->set('filas', filasCargaRapida([['Té', '3', '4']]))
        ->set('sucursal_id', (string) $sucursalB->id)
        ->call('guardar')
        ->assertHasErrors('sucursal_id');
    expect(Producto::withoutGlobalScopes()->count())->toBe(0);
});

test('A1 another company barcodes and quick loads do not affect this company', function () {
    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    productoDe($empresaB, ['nombre' => 'Producto de B', 'codigo_barras' => '555']);
    $unidadB = new UnidadMedida(['nombre' => 'Unidad', 'abreviatura' => 'und.']);
    $unidadB->save();
    $importacionB = app(PrepararCargaRapida::class)->crear($adminB, filasCargaRapida([['Abierta de B', '1']]), null);

    $this->actingAs($this->admin);
    // Pasar la revisión de B como «anterior» no la cancela.
    app(PrepararCargaRapida::class)->crear($this->admin, filasCargaRapida([['Mismo código que B', '2', '', '555']]), null, $importacionB->id);
    expect(ImportacionProducto::withoutGlobalScopes()->find($importacionB->id)->estado)->toBe(ImportacionProducto::REVISION);

    Livewire::test(CargaRapidaProductos::class)
        ->set('filas', filasCargaRapida([['Mismo código que B', '2', '', '555']]))
        ->call('guardar')->assertHasNoErrors()->assertSee('Productos guardados');

    expect(Producto::query()->where('codigo_barras', '555')->sole()->empresa_id)->toBe($this->empresa->id);
});

test('sellers cannot open the quick load or run it', function () {
    $vendedor = User::factory()->vendedor($this->sucursal)->create();
    $this->actingAs($vendedor);

    $this->get(route('productos.carga-rapida'))->assertForbidden();
    $this->get(route('productos.index'))->assertOk()->assertDontSee(route('productos.carga-rapida'));
    expect(fn () => app(PrepararCargaRapida::class)->crear($vendedor, filasCargaRapida([['Agua', '3', '5']]), null))
        ->toThrow(AuthorizationException::class);
    expect(Producto::query()->count())->toBe(0);
});

test('the products screen offers the quick load and the file import screen does not show or open quick loads', function () {
    $this->get(route('productos.index'))->assertOk()
        ->assertSee('data-test="boton-carga-rapida"', false)
        ->assertSee('data-test="productos-vacio"', false)
        // El mismo texto en todos los accesos a la importación: encabezado y estado vacío.
        ->assertSeeInOrder(['Importar desde Excel', 'Importar desde Excel'])
        ->assertDontSee('Tengo un Excel');
    $this->get(route('productos.carga-rapida'))->assertOk()->assertSee('Importar desde Excel');

    $importacion = app(PrepararCargaRapida::class)->crear($this->admin, filasCargaRapida([['Agua', '3']]), null);

    Livewire::test(ImportarProductos::class)->assertDontSee('Carga rápida');
    Livewire::test(ImportarProductos::class, ['importacionId' => $importacion->id])->assertSet('importacionId', null);

    productoDe($this->empresa);
    $this->get(route('productos.index'))->assertOk()->assertDontSee('data-test="productos-vacio"', false);
});

test('the quick load starts with 10 empty rows and shows no tabs without the Servicios capacity', function () {
    Livewire::test(CargaRapidaProductos::class)
        ->assertCount('filas', 10)
        ->assertSet('tipo', CargaRapidaProductos::PRODUCTOS)
        ->assertDontSee('data-test="carga-rapida-tipos"', false)
        ->assertSee('Guardar productos')
        // Sin la capacidad no se puede pasar a servicios, ni llamando al método.
        ->call('cambiarTipo', CargaRapidaProductos::SERVICIOS)
        ->assertSet('tipo', CargaRapidaProductos::PRODUCTOS);

    expect(fn () => app(PrepararCargaRapida::class)->crear($this->admin, [['nombre' => 'Lavado', 'precio' => '20']], null, null, true))
        ->toThrow(AuthorizationException::class);
});

test('with Servicios the quick load opens on the Servicios tab and saves services without stock', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Servicios, [Capacidad::Servicios]);

    $pantalla = Livewire::test(CargaRapidaProductos::class)
        ->assertSet('tipo', CargaRapidaProductos::SERVICIOS)
        ->assertSee('data-test="carga-rapida-tipos"', false)
        ->assertSeeInOrder(['Servicios', 'Productos'])
        ->assertSee('Nombre del servicio')
        ->assertDontSee('Stock actual')
        ->assertCount('filasServicios', 10)
        ->set('filas', filasCargaRapida([['Aceite 1 L', '40', '6']]))
        // Una petición manipulada con stock y código en la fila de un servicio no los guarda.
        ->set('filasServicios', [['nombre' => 'Cambio de aceite', 'precio' => '50', 'stock' => '9', 'codigo' => '777'], ['nombre' => 'Lavado', 'precio' => '25,50']])
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Servicios guardados')
        ->assertSee('Ver servicios');

    $servicios = Producto::query()->get()->keyBy('nombre');
    $unidad = UnidadMedida::query()->findOrFail($servicios['Lavado']->unidad_medida_id);

    expect($servicios)->toHaveCount(2)
        ->and($servicios->every(fn (Producto $p) => $p->es_servicio && ! $p->controla_stock && ! $p->controla_vencimiento && $p->codigo_barras === null))->toBeTrue()
        ->and($servicios['Lavado']->precio_consumidor)->toBe('25.50')
        ->and([$unidad->nombre, $unidad->unidad_medida_sin])->toBe(['Servicio', 58])
        ->and(DB::table('stock_niveles')->exists())->toBeFalse()
        ->and(OperacionInventario::query()->exists())->toBeFalse();

    // La pestaña Productos conservó su fila y guarda productos con stock, como siempre.
    $pantalla->call('nuevaCarga')
        ->call('cambiarTipo', CargaRapidaProductos::PRODUCTOS)
        ->assertSee('Stock actual')
        ->set('filas', filasCargaRapida([['Aceite 1 L', '40', '6']]))
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Productos guardados');

    $aceite = Producto::query()->where('nombre', 'Aceite 1 L')->sole();
    expect($aceite->es_servicio)->toBeFalse()->and($aceite->controla_stock)->toBeTrue()
        ->and((string) DB::table('stock_niveles')->where('producto_id', $aceite->id)->value('cantidad'))->toBe('6.000');
});

test('switching tabs keeps each tab rows and a services load is rejected if the capacity is turned off before saving', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Servicios, [Capacidad::Servicios]);

    Livewire::test(CargaRapidaProductos::class)
        ->set('filasServicios.0.nombre', 'Diagnóstico')
        ->call('cambiarTipo', CargaRapidaProductos::PRODUCTOS)
        ->set('filas.0.nombre', 'Bujía')
        ->call('cambiarTipo', CargaRapidaProductos::SERVICIOS)
        ->assertSet('filasServicios.0.nombre', 'Diagnóstico')
        ->assertSet('filas.0.nombre', 'Bujía');

    $importacion = app(PrepararCargaRapida::class)->crear($this->admin, [['nombre' => 'Diagnóstico', 'precio' => '80']], null, null, true);
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, []);

    expect(fn () => app(ConfirmarImportacionProductos::class)->ejecutar($this->admin, $importacion->refresh(), false, (string) $importacion->resumen['firma']))
        ->toThrow(AuthorizationException::class);
    expect(Producto::query()->count())->toBe(0);
});

test('the repeated name warning says service or product depending on what already exists', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Servicios, [Capacidad::Servicios]);
    productoDe($this->empresa, ['nombre' => 'Lavado', 'controla_stock' => false, 'es_servicio' => true]);
    productoDe($this->empresa, ['nombre' => 'Aceite 1 L']);

    $importacion = app(PrepararCargaRapida::class)->crear($this->admin, [['nombre' => 'Lavado', 'precio' => '20'], ['nombre' => 'Aceite 1 L', 'precio' => '40']], null, null, true);
    $avisos = $importacion->filas()->orderBy('fila')->pluck('advertencias')->all();

    expect($avisos[0])->toBe(['Ya tienes un servicio con este nombre; revisa que no sea el mismo.'])
        ->and($avisos[1])->toBe(['Ya tienes un producto con este nombre; revisa que no sea el mismo.']);
});

test('the services screen offers the quick load to administrators only', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::Servicios, [Capacidad::Servicios]);

    $this->get(route('servicios.index'))->assertOk()
        ->assertSee('data-test="boton-carga-rapida"', false)
        ->assertSee(route('productos.carga-rapida'));

    $this->actingAs(User::factory()->vendedor($this->sucursal)->create());
    $this->get(route('servicios.index'))->assertOk()->assertDontSee(route('productos.carga-rapida'));
});
