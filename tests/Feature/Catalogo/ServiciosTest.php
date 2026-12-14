<?php

use App\Domain\AgenteMozi\ContextoAgente;
use App\Domain\AgenteMozi\Datos\CatalogoDatos;
use App\Domain\AgenteMozi\Datos\ConsultaDatos;
use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Catalogo\Actions\GuardarServicio;
use App\Domain\Creditos\Actions\RegistrarAbono;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\Actions\RegistrarTraspaso;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Periodo;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Enums\Capacidad;
use App\Enums\Rubro;
use App\Enums\TipoOperacionInventario;
use App\Livewire\Catalogo\ProductoFormulario;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Catalogo\ServicioFormulario;
use App\Livewire\Catalogo\Servicios;
use App\Livewire\Ventas\Pos;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\OperacionInventario;
use App\Models\PagoVenta;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Servicios, etapa SV1 (ESPECIFICACION_SERVICIOS.md § 11). Taller con la capacidad Servicios: «Cambio de aceite»
 * (servicio, Bs 50) y «Filtro de aceite» (producto con stock, Bs 30, 5 unidades en Casa Matriz). La empresa B tiene
 * su propio servicio para las pruebas de aislamiento.
 */

/**
 * @param  array<string, mixed>  $datos
 */
function crearServicio(User $actor, array $datos = []): Producto
{
    return app(GuardarServicio::class)->crear($actor, $datos + ['nombre' => 'Cambio de aceite', 'precio_consumidor' => '50']);
}

function activarServicios(User $admin, Empresa $empresa): void
{
    app(CambiarFuncionesEmpresa::class)->ejecutar($admin, $empresa, Rubro::Servicios, [Capacidad::Servicios]);
}

beforeEach(function () {
    [$this->otra, $this->adminOtra] = empresaConAdministrador();
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->matriz = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    $this->filtro = productoDe($this->empresa, ['nombre' => 'Filtro de aceite', 'sku' => 'FIL-01', 'precio_consumidor' => '30.00']);

    $this->actingAs($this->adminOtra);
    activarServicios($this->adminOtra, $this->otra);
    $this->servicioOtra = crearServicio($this->adminOtra, ['nombre' => 'Lavado de motor']);

    $this->actingAs($this->admin);
    activarServicios($this->admin, $this->empresa);
    $this->servicio = crearServicio($this->admin);
    cargarStock($this->admin, $this->matriz, $this->filtro, '5');
});

test('SV1 a service ignores tampered stock fields, gets the «Servicio» unit (SIN 58) and an automatic code', function () {
    $servicio = crearServicio($this->admin, [
        'nombre' => 'Alineado', 'precio_consumidor' => '80,50', 'controla_stock' => true, 'controla_vencimiento' => true,
        'stock_minimo' => '5', 'marca' => 'Bosch', 'codigo_barras' => '7770001', 'es_servicio' => false, 'clase' => Producto::CLASE_MATERIA_PRIMA,
    ])->refresh();
    $unidad = UnidadMedida::query()->findOrFail($servicio->unidad_medida_id);

    expect($servicio->es_servicio)->toBeTrue()
        ->and($servicio->controla_stock)->toBeFalse()
        ->and($servicio->controla_vencimiento)->toBeFalse()
        ->and($servicio->clase)->toBe(Producto::CLASE_VENTA)
        ->and($servicio->stock_minimo)->toBe('0.000')
        ->and($servicio->marca)->toBeNull()
        ->and($servicio->codigo_barras)->toBeNull()
        ->and($servicio->precio_consumidor)->toBe('80.50')
        ->and($servicio->sku)->not->toBeNull()
        ->and($unidad->only(['nombre', 'abreviatura', 'unidad_medida_sin']))->toBe(['nombre' => 'Servicio', 'abreviatura' => 'serv.', 'unidad_medida_sin' => 58])
        // La unidad se crea una sola vez por empresa.
        ->and(UnidadMedida::query()->where('nombre', 'Servicio')->count())->toBe(1)
        ->and($this->servicio->unidad_medida_id)->toBe($unidad->id)
        ->and(Auditoria::query()->where('accion', 'producto.creado')->where('entidad_id', $servicio->id)->exists())->toBeTrue();
});

test('SV1 a service never takes initial stock and the database rejects a service that controls stock', function () {
    expect(fn () => app(GuardarProducto::class)->crear($this->admin, [
        'nombre' => 'Pintado', 'precio_consumidor' => '100', 'unidad_medida_id' => $this->servicio->unidad_medida_id, 'es_servicio' => true,
    ], null, ['sucursal_id' => $this->matriz->id, 'cantidad' => '3', 'clave' => (string) Str::uuid()]))
        ->toThrow(ValidationException::class, 'no lleva stock inicial');

    expect(fn () => DB::table('productos')->where('id', $this->servicio->id)->update(['controla_stock' => true]))->toThrow(QueryException::class);
    expect(Producto::query()->where('nombre', 'Pintado')->exists())->toBeFalse()
        ->and($this->filtro->refresh()->es_servicio)->toBeFalse();
});

test('SV1 the kind never changes: a product is not edited as a service, nor a service as a product (P4)', function () {
    expect(fn () => app(GuardarServicio::class)->actualizar($this->admin, $this->filtro, ['nombre' => 'Filtro', 'precio_consumidor' => '30']))
        ->toThrow(HttpException::class);

    // Por GuardarProducto (p. ej. una petición manipulada): la marca no cambia y el servicio sigue sin stock.
    app(GuardarProducto::class)->actualizar($this->admin, $this->servicio, [
        'nombre' => 'Cambio de aceite', 'precio_consumidor' => '55', 'unidad_medida_id' => $this->servicio->unidad_medida_id,
        'controla_stock' => true, 'es_servicio' => false,
    ]);
    app(GuardarProducto::class)->actualizar($this->admin, $this->filtro, [
        'nombre' => 'Filtro de aceite', 'precio_consumidor' => '30', 'unidad_medida_id' => $this->filtro->unidad_medida_id, 'es_servicio' => true,
    ]);

    expect($this->servicio->refresh()->only(['es_servicio', 'controla_stock', 'precio_consumidor']))
        ->toBe(['es_servicio' => true, 'controla_stock' => false, 'precio_consumidor' => '55.00'])
        ->and($this->filtro->refresh()->es_servicio)->toBeFalse()
        ->and($this->filtro->controla_stock)->toBeTrue();

    Livewire::test(ProductoFormulario::class, ['producto' => $this->servicio])->assertNotFound();
    Livewire::test(ServicioFormulario::class, ['producto' => $this->filtro])->assertNotFound();
});

test('SV1 the reduced form creates and edits a service', function () {
    Livewire::test(ServicioFormulario::class)
        ->set('nombre', 'Balanceo')
        ->set('precio_consumidor', '40')
        ->set('masPrecios', true)
        ->set('precio_mayorista', '35')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('servicios.index'));

    $balanceo = Producto::query()->where('nombre', 'Balanceo')->sole();
    expect($balanceo->only(['es_servicio', 'controla_stock', 'precio_consumidor', 'precio_mayorista']))
        ->toBe(['es_servicio' => true, 'controla_stock' => false, 'precio_consumidor' => '40.00', 'precio_mayorista' => '35.00']);

    Livewire::test(ServicioFormulario::class, ['producto' => $balanceo])
        ->assertSet('masPrecios', true)
        ->set('precio_consumidor', '45')
        ->set('activo', false)
        ->call('guardar')
        ->assertHasNoErrors();

    expect($balanceo->refresh()->only(['precio_consumidor', 'activo']))->toBe(['precio_consumidor' => '45.00', 'activo' => false]);
});

test('SV1 Servicios lists only services and Productos (with its CSV) only products', function () {
    $this->get(route('servicios.index'))->assertOk()->assertSee('Cambio de aceite')->assertDontSee('Filtro de aceite')
        // Aislamiento: el servicio de la otra empresa no aparece.
        ->assertDontSee('Lavado de motor');

    Livewire::test(Productos::class)->assertSee('Filtro de aceite')->assertDontSee('Cambio de aceite');
    Livewire::test(Servicios::class)->set('buscar', 'aceite')->assertSee('Cambio de aceite')->assertDontSee('Filtro de aceite');

    $csv = $this->get(route('productos.exportar'))->assertOk()->streamedContent();
    expect($csv)->toContain('Filtro de aceite')->not->toContain('Cambio de aceite');

    // El menú muestra Servicios debajo de Productos.
    $html = $this->get(route('servicios.index'))->getContent();
    expect(strpos($html, route('productos.index')))->toBeLessThan(strpos($html, route('servicios.index').'"'));
});

test('SV1 without the capability the menu and routes disappear, and services keep selling', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa->fresh(), Rubro::General, []);

    $this->get(route('servicios.index'))->assertNotFound();
    $this->get(route('servicios.crear'))->assertNotFound();
    $this->get(route('servicios.editar', $this->servicio))->assertNotFound();
    $this->get(route('productos.index'))->assertOk()->assertDontSee(route('servicios.index'));
    expect(fn () => crearServicio($this->admin, ['nombre' => 'Pintado']))->toThrow(AuthorizationException::class);

    $venta = confirmarVenta($this->admin, crearPedido($this->admin, $this->matriz, [['producto_id' => $this->servicio->id, 'cantidad' => '1']]), ['metodo' => 'efectivo']);
    expect($venta->total)->toBe('50.00');
});

test('SV1 a seller without productos.gestionar sees Servicios but cannot create or edit', function () {
    $vendedor = User::factory()->vendedor($this->matriz)->create();
    $this->actingAs($vendedor);

    $this->get(route('servicios.index'))->assertOk()->assertSee('Cambio de aceite')->assertDontSee(route('servicios.crear'));
    $this->get(route('servicios.crear'))->assertForbidden();
    $this->get(route('servicios.editar', $this->servicio))->assertForbidden();
    expect(fn () => crearServicio($vendedor, ['nombre' => 'Pintado']))->toThrow(AuthorizationException::class);
});

test('SV1 company B cannot see, edit or sell a service of company A by changing ids', function () {
    $this->get(route('servicios.editar', $this->servicioOtra))->assertNotFound();
    expect(fn () => app(GuardarServicio::class)->actualizar($this->admin, $this->servicioOtra, ['nombre' => 'Mío', 'precio_consumidor' => '1']))
        ->toThrow(HttpException::class);
    expect(fn () => crearPedido($this->admin, $this->matriz, [['producto_id' => $this->servicioOtra->id, 'cantidad' => '1']]))
        ->toThrow(ValidationException::class);

    expect(Producto::withoutGlobalScopes()->findOrFail($this->servicioOtra->id)->nombre)->toBe('Lavado de motor');
});

test('SV1 a sale of only services moves no stock, keeps its V number and repeating it duplicates nothing', function () {
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->matriz->cajaPrincipal(), '100.00');
    $datos = [
        'sucursal_id' => $this->matriz->id, 'cliente_id' => null,
        'lineas' => [['producto_id' => $this->servicio->id, 'cantidad' => '2', 'tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => '0']],
        'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => (string) Str::uuid(),
    ];
    $pago = ['metodo' => 'efectivo', 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null, 'clave' => (string) Str::uuid()];

    $venta = app(VenderEnPos::class)->ejecutar($this->admin, $datos, $pago);
    $conteos = fn () => [Venta::query()->count(), PagoVenta::query()->count(), MovimientoCaja::query()->count(), OperacionInventario::query()->count(), MovimientoStock::query()->count()];
    $antes = $conteos();
    $repetida = app(VenderEnPos::class)->ejecutar($this->admin, $datos, $pago);
    $operacion = OperacionInventario::query()->where('tipo', TipoOperacionInventario::Venta)->sole();

    expect($repetida->id)->toBe($venta->id)
        ->and($conteos())->toBe($antes)
        ->and($venta->total)->toBe('100.00')
        ->and($venta->numero)->toBe($operacion->numero)
        ->and($operacion->total_lineas)->toBe(0)
        ->and(MovimientoStock::query()->where('operacion_id', $operacion->id)->count())->toBe(0)
        ->and(DB::table('stock_niveles')->where('producto_id', $this->servicio->id)->exists())->toBeFalse();
});

test('SV1 a sale of a service and a product only moves the product stock', function () {
    $pedido = crearPedido($this->admin, $this->matriz, [
        ['producto_id' => $this->servicio->id, 'cantidad' => '1'], ['producto_id' => $this->filtro->id, 'cantidad' => '2'],
    ]);
    $venta = confirmarVenta($this->admin, $pedido, ['metodo' => 'efectivo']);

    expect($venta->total)->toBe('110.00')
        ->and(stockDe($this->matriz, $this->filtro))->toBe('3.000')
        ->and(MovimientoStock::query()->where('producto_id', $this->servicio->id)->exists())->toBeFalse();
});

test('SV1 a Bs 200 service on credit: 50 Monday, 30 Tuesday and 120 Thursday are collected on their own days', function () {
    $irA = fn (string $momento) => $this->travelTo(CarbonImmutable::parse($momento, 'America/La_Paz'));
    $abonar = fn (Venta $venta, string $monto) => app(RegistrarAbono::class)->ejecutar($this->admin, $venta, [
        'sucursal_id' => $this->matriz->id, 'metodo' => 'efectivo', 'monto' => $monto, 'efectivo' => null,
        'electronico' => null, 'nota' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    $cliente = new Cliente(['nombre' => 'Carlos Mendoza', 'documento' => '4455667']);
    $cliente->save();

    $irA('2026-10-19 10:00');
    $pedido = crearPedido($this->admin, $this->matriz, [['producto_id' => $this->servicio->id, 'cantidad' => '4']], ['cliente_id' => $cliente->id]);
    $venta = confirmarVenta($this->admin, $pedido, ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '50']);
    $irA('2026-10-20 16:00');
    $abonar($venta, '30');
    $irA('2026-10-22 09:00');
    $abonar($venta, '120');

    expect($venta->refresh()->saldo_pendiente)->toBe('0.00')
        ->and(Cobros::porDia($this->empresa->id, Periodo::rango('2026-10-19', '2026-10-22')))
        ->toBe(['2026-10-19' => '50.00', '2026-10-20' => '30.00', '2026-10-22' => '120.00']);
});

test('SV1 purchases, adjustments and transfers reject a service on the server', function () {
    expect(fn () => cargarStock($this->admin, $this->matriz, $this->servicio, '3'))->toThrow(ValidationException::class, 'no controla stock');
    expect(fn () => app(RegistrarTraspaso::class)->ejecutar($this->admin, [
        'sucursal_id' => $this->matriz->id, 'sucursal_destino_id' => $this->norte->id, 'nota' => null,
        'lineas' => [$this->servicio->id => '1'], 'clave' => (string) Str::uuid(),
    ]))->toThrow(ValidationException::class);
    expect(fn () => app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'salida', 'motivo' => 'merma', 'sucursal_id' => $this->matriz->id, 'nota' => 'Prueba',
        'lineas' => [$this->servicio->id => '1'], 'clave' => (string) Str::uuid(),
    ]))->toThrow(ValidationException::class);

    expect(MovimientoStock::query()->where('producto_id', $this->servicio->id)->exists())->toBeFalse();
});

test('SV1 the POS shows a service as «Servicio» instead of a stock figure', function () {
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->matriz->cajaPrincipal(), '100.00');

    // El servicio es el único producto sin control de stock de la empresa.
    Livewire::test(Pos::class)->assertSee('Cambio de aceite')->assertSeeHtml('<i></i> Servicio</span>')->assertDontSee('Sin control');
});

test('SV2 Agente Mozi tells services apart in the catalog and in what was sold', function () {
    confirmarVenta($this->admin, crearPedido($this->admin, $this->matriz, [
        ['producto_id' => $this->servicio->id, 'cantidad' => '2'], ['producto_id' => $this->filtro->id, 'cantidad' => '1'],
    ]), ['metodo' => 'efectivo']);
    $consulta = fn (array $argumentos) => (new ConsultaDatos(new CatalogoDatos(ContextoAgente::desde($this->admin))))->ejecutar($argumentos);

    $productos = collect($consulta(['source' => 'productos', 'fields' => ['nombre', 'tipo', 'stock', 'control_stock']])['filas'])->keyBy('nombre');
    $vendido = collect($consulta(['source' => 'productos_vendidos', 'group_by' => ['tipo'], 'measures' => ['importe']])['filas'])->keyBy('tipo');

    expect($productos['Cambio de aceite'])->toMatchArray(['tipo' => 'servicio', 'stock' => null, 'control_stock' => 'servicio'])
        ->and($productos['Filtro de aceite'])->toMatchArray(['tipo' => 'producto', 'control_stock' => 'controla stock'])
        ->and((float) $vendido['servicio']['importe'])->toBe(100.0)
        ->and((float) $vendido['producto']['importe'])->toBe(30.0);
});

test('SV2 the Empresas de servicios page is in the Rubros menu, the footer, the rubros page and the home page', function () {
    auth()->logout();
    $url = route('sitio.rubro-servicios');
    $enlace = 'href="'.$url.'"';

    expect($url)->toEndWith('/rubros/empresas-de-servicios');

    $pagina = $this->get($url)->assertOk()->getContent();
    expect($pagina)->toContain('Sistema para empresas de servicios en')->toContain('Servicios sin inventario')
        ->and(Str::between($pagina, 'id="dd-rubros"', 'Ver todos los rubros'))->toContain($enlace)->toContain('Empresas de servicios')
        ->and(Str::after($pagina, '<footer class="site-footer">'))->toContain($enlace);

    expect(Str::after($this->get(route('sitio.rubros'))->assertOk()->getContent(), '</header>'))
        ->toContain($enlace)->toContain('Sistema para empresas de servicios')->toContain('feature-resto')
        ->and(Str::between($this->get(route('home'))->assertOk()->getContent(), 'class="fit-list"', '</ul>'))->toContain($enlace)
        ->and($this->get(route('sitio.sitemap'))->getContent())->toContain($url);
});

test('SV1 the Empresas de servicios rubro turns on Servicios and suggests no categories', function () {
    expect(Rubro::Servicios->capacidades())->toBe([Capacidad::Servicios])
        ->and(Rubro::Servicios->categoriasSugeridas())->toBe([])
        ->and($this->empresa->fresh()->rubro)->toBe(Rubro::Servicios)
        ->and($this->empresa->fresh()->capacidadesActivas())->toBe([Capacidad::Servicios]);
});
