<?php

use App\Domain\Catalogo\Actions\ConfigurarMinimosSucursal;
use App\Domain\Reportes\Consultas\PanelInicio;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Livewire\Reportes\Panel;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Livewire\Livewire;

/*
 * «Reponer pronto» (pedido del propietario, 31/12/2026): las sucursales ven solo productos que manejan; el administrador
 * de una empresa con producción ve además las materias primas, aparte. Reportes › Inventario separa las dos clases.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador(['nombre' => 'Cyclone de prueba']);
    guiaTerminada($this->empresa);
    $this->fabrica = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Fábrica']);
    $this->alemana = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Av. Alemana']);
    $this->actingAs($this->admin);
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::Produccion]);

    $this->jabon = productoDe($this->empresa, ['nombre' => 'Jabón líquido', 'stock_minimo' => '10']);
    $this->cera = productoDe($this->empresa, ['nombre' => 'Cera en pasta', 'stock_minimo' => '10']);
    $this->lustra = productoDe($this->empresa, ['nombre' => 'Lustramuebles', 'stock_minimo' => '10']);
    $this->aceite = productoDe($this->empresa, ['nombre' => 'Aceite de almendras', 'stock_minimo' => '2', 'clase' => Producto::CLASE_MATERIA_PRIMA]);

    // Av. Alemana: jabón 8 de 10, cera 2 de 10 (lo más urgente). Nunca tuvo lustramuebles ni aceite. Fábrica: aceite 1 de 2.
    cargarStock($this->admin, $this->alemana, $this->jabon, '8');
    cargarStock($this->admin, $this->alemana, $this->cera, '2');
    cargarStock($this->admin, $this->fabrica, $this->aceite, '1');
    cargarStock($this->admin, $this->fabrica, $this->lustra, '50');
    $this->encargada = User::factory()->vendedor($this->alemana)->create(['name' => 'Erika Prueba',
        'rol_id' => rolPorDefecto($this->empresa, Rol::PLANTILLA_ENCARGADO)]);
});

test('a branch sees only the products it carries, never raw materials, even with the production permission', function () {
    darExtras($this->encargada, Permiso::ReportesVer, Permiso::ProduccionGestionar);

    $this->actingAs($this->encargada)->get(route('dashboard'))->assertOk()
        ->assertSee('data-test="reponer-productos"', false)->assertDontSee('data-test="reponer-materias"', false)
        ->assertSeeInOrder(['Reponer pronto', 'Cera en pasta', 'Quedan 2', 'Jabón líquido', 'Quedan 8'])
        ->assertDontSee('Aceite de almendras')->assertDontSee('Lustramuebles');

    $this->actingAs(User::factory()->vendedor($this->alemana)->create())->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Reponer pronto', 'Cera en pasta', 'Jabón líquido'])
        ->assertDontSee('data-test="reponer-materias"', false)->assertDontSee('Aceite de almendras');
});

test('the administrator sees products and raw materials in two cards, with the same total as the stat and the report', function () {
    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['data-test="reponer-productos"', 'Productos', 'Cera en pasta', 'Av. Alemana', 'Jabón líquido',
            'data-test="reponer-materias"', 'Materias primas', 'Aceite de almendras', 'Fábrica', 'Más vendidos'], false)
        ->assertSee(e(route('reportes', ['pestana' => 'inventario', 'ver' => 'reponer', 'tipo' => 'materias'])), false)
        ->assertDontSee('Lustramuebles');

    expect(PanelInicio::reponer($this->empresa->id, null)['total'])->toBe(2)
        ->and(PanelInicio::reponer($this->empresa->id, null, Producto::CLASE_MATERIA_PRIMA)['total'])->toBe(1)
        ->and(PanelInicio::reponer($this->empresa->id, null, limite: 1))->total->toBe(2)->filas->toHaveCount(1);

    // En una sucursal sin materias primas, la segunda tarjeta lo dice en vez de listar todo «Sin stock».
    $this->withSession([User::SESION_SUCURSAL => $this->alemana->id])->get(route('dashboard'))->assertOk()
        ->assertSee('Ninguna materia prima está en o bajo su stock mínimo.')->assertDontSee('Aceite de almendras');
});

test('without production the administrator keeps a single card', function () {
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa->refresh(), Rubro::General, []);

    $this->get(route('dashboard'))->assertOk()->assertSee('data-test="reponer-productos"', false)
        ->assertDontSee('data-test="reponer-materias"', false)->assertDontSee('Aceite de almendras');
    Livewire::withQueryParams(['pestana' => 'inventario', 'tipo' => 'materias'])->test(Panel::class)
        ->assertDontSee('data-test="reporte-tipo"', false)->assertSee('Jabón líquido')->assertDontSee('Aceite de almendras');
});

test('a product that ran out still shows, and an own minimum makes the branch carry it; saving empty minimums does not', function () {
    app(ConfigurarMinimosSucursal::class)->ejecutar($this->admin, $this->lustra, [$this->alemana->id => '']);
    $nombres = fn (): array => PanelInicio::reponer($this->empresa->id, $this->alemana->id)['filas']->pluck('nombre')->all();
    expect($nombres())->toBe(['Cera en pasta', 'Jabón líquido']);

    // Se vendió todo: sigue en la lista, primero.
    confirmarVenta($this->admin, crearPedido($this->admin, $this->alemana, [['producto_id' => $this->jabon->id, 'cantidad' => '8']]), ['metodo' => 'efectivo']);
    expect($nombres())->toBe(['Jabón líquido', 'Cera en pasta']);

    app(ConfigurarMinimosSucursal::class)->ejecutar($this->admin, $this->lustra, [$this->alemana->id => '4']);
    expect($nombres())->toBe(['Jabón líquido', 'Lustramuebles', 'Cera en pasta']);
});

test('the inventory report separates products, raw materials or both, and its CSV uses the same filters', function () {
    $panel = Livewire::withQueryParams(['pestana' => 'inventario'])->test(Panel::class)
        ->assertSet('tipo', 'productos')->assertSee('Lustramuebles')->assertDontSee('Aceite de almendras')
        ->set('existencias', 'reponer')->assertSeeHtmlInOrder(['Cera en pasta', 'Jabón líquido'])->assertDontSee('Lustramuebles')
        ->set('tipo', 'materias')->assertSee('Aceite de almendras')->assertDontSee('Cera en pasta')
        ->set('tipo', 'ambos')->assertSeeHtmlInOrder(['Cera en pasta', 'Aceite de almendras', 'Materia prima', 'Jabón líquido']);
    expect($panel->viewData('filtrosCsv'))->toMatchArray(['pestana' => 'inventario', 'ver' => 'reponer', 'tipo' => 'ambos']);

    $csv = $this->get(route('reportes.exportar', $panel->viewData('filtrosCsv')))->assertOk()->streamedContent();
    expect($csv)->toContain('Tipo')->toContain('"Materia prima"')->toContain('Cera en pasta')->not->toContain('Lustramuebles');
    $productos = $this->get(route('reportes.exportar', ['pestana' => 'inventario']))->streamedContent();
    expect($productos)->toContain('Lustramuebles')->not->toContain('Aceite de almendras')->not->toContain('Tipo');

    // Un valor inventado vuelve a productos, también en el CSV.
    Livewire::withQueryParams(['pestana' => 'inventario', 'tipo' => 'x', 'ver' => 'x'])->test(Panel::class)
        ->assertSet('tipo', 'productos')->assertSet('existencias', 'todo');
    expect($this->get(route('reportes.exportar', ['pestana' => 'inventario', 'tipo' => 'x']))->streamedContent())->not->toContain('Aceite de almendras');
});

test('restocking never crosses companies nor branches', function () {
    [$otra, $adminB] = empresaConAdministrador(['nombre' => 'Empresa B']);
    guiaTerminada($otra);

    $this->actingAs($adminB)->get(route('dashboard'))->assertOk()->assertDontSee('Cera en pasta')->assertDontSee('Aceite de almendras');
    expect(PanelInicio::reponer($otra->id, $this->alemana->id)['total'])->toBe(0);

    // La encargada pide otra sucursal en la URL del CSV: recibe solo la suya.
    darExtras($this->encargada, Permiso::ReportesVer);
    $csv = $this->actingAs($this->encargada)->get(route('reportes.exportar', ['pestana' => 'inventario', 'sucursal' => $this->fabrica->id]))->streamedContent();
    expect($csv)->toContain('Av. Alemana')->not->toContain('Fábrica');
});
