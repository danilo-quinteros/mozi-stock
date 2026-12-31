<?php

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Caja\Actions\CerrarTurnoCaja;
use App\Domain\Creditos\Actions\DefinirCondicionesCredito;
use App\Domain\Creditos\Actions\RegistrarAbono;
use App\Domain\Egresos\Actions\RegistrarEgreso;
use App\Enums\Permiso;
use App\Livewire\Reportes\Panel;
use App\Models\CategoriaEgreso;
use App\Models\Cliente;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Reportes generales con las pestañas arriba (pedido del propietario, 31/12/2026): cada pestaña muestra solo sus cifras,
 * y cada tarjeta abre la lista de donde sale su número, también en el CSV.
 */

function enElReporte(string $momento): void
{
    test()->travelTo(CarbonImmutable::parse($momento, 'America/La_Paz'));
}

function ventaReporte(object $t, string $cantidad, array $pago, ?Cliente $cliente = null, ?string $vence = null): Venta
{
    $venta = confirmarVenta($t->admin, crearPedido($t->admin, $t->matriz,
        [['producto_id' => $t->leche->id, 'cantidad' => $cantidad]], $cliente ? ['cliente_id' => $cliente->id] : []), $pago);

    if ($vence !== null) {
        app(DefinirCondicionesCredito::class)->ejecutar($t->admin, $venta, ['tipo' => 'unico', 'vencimiento' => $vence]);
    }

    return $venta->refresh();
}

function csvReporte(array $filtros): string
{
    return test()->get(route('reportes.exportar', $filtros))->assertOk()->streamedContent();
}

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    guiaTerminada($this->empresa);
    $this->matriz = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    $this->leche = productoDe($this->empresa, ['nombre' => 'Leche 1L', 'precio_consumidor' => '20.00', 'stock_minimo' => '0']);
    $this->actingAs($this->admin);
    enElReporte('2026-09-10 08:00');
    cargarStock($this->admin, $this->matriz, $this->leche, '100');
    [$this->carlos, $this->diana] = [new Cliente(['nombre' => 'Carlos Mendoza']), new Cliente(['nombre' => 'Diana Flores'])];
    $this->carlos->save();
    $this->diana->save();
});

test('the topics come first and each one shows only its own figures', function () {
    $panel = Livewire::test(Panel::class)
        ->assertSeeHtmlInOrder(['reporte-temas', 'reporte-filtros', 'reporte-tarjetas', 'reporte-lista'])
        ->assertSee('Rango de fechas')->assertSee('Venta neta')->assertSee('Cotizaciones pendientes')
        ->assertDontSee('Total cobrado')->assertDontSee('Todo el inventario')->assertDontSee('Clientes con saldo')
        ->set('pestana', 'cobros')->assertSee('Rango de fechas')->assertSee('Total cobrado')->assertDontSee('Venta neta')->assertDontSee('Valor vendido')
        ->set('pestana', 'inventario')->assertSee('Todo el inventario')->assertSee('Existencias de este momento')
        ->assertDontSee('Rango de fechas')->assertDontSee('Total cobrado')->assertDontSee('Valor vendido')
        ->set('pestana', 'creditos')->assertSee('Clientes con saldo')->assertSee('Saldos de este momento')
        ->assertDontSee('Rango de fechas')->assertDontSee('Todo el inventario');

    // Un solo botón de exportar, y lo buscado en una pestaña no sigue en otra.
    expect(substr_count($panel->html(), route('reportes.exportar')))->toBe(1);
    $panel->set('buscar', 'Carlos')->set('pestana', 'inventario')->assertSet('buscar', '')->assertSee('Leche 1L');

    // Un valor inventado desde el navegador vuelve al primero.
    $panel->set('medio', 'x')->assertSet('medio', 'todos')->set('saldos', 'x')->assertSet('saldos', 'todos')
        ->set('vista', 'x')->assertSet('vista', 'ventas')->set('existencias', 'x')->assertSet('existencias', 'todo');
});

test('net sale and collections compare with the same days of the previous month', function () {
    enElReporte('2026-09-15 10:00');
    ventaReporte($this, '4', ['metodo' => 'efectivo']);              // Bs 80
    enElReporte('2026-09-25 10:00');
    ventaReporte($this, '10', ['metodo' => 'efectivo']);             // fuera: después del día 20
    enElReporte('2026-10-20 10:00');
    ventaReporte($this, '5', ['metodo' => 'efectivo']);              // Bs 100: 25 % más

    $panel = Livewire::test(Panel::class)->assertSee('Subió 25 %')->assertSee('Antes Bs 80,00 · 1 – 20 sep 2026');
    expect($panel->viewData('variacion'))->toMatchArray(['signo' => 1, 'porcentaje' => '25', 'antes' => '80.00']);
    $panel->set('pestana', 'cobros')->assertSee('Subió 25 %');

    // «Hoy» va a medias: dice cuánto fue ayer, sin porcentaje. Sin nada antes, tampoco se inventa uno.
    $panel->call('elegirRango', 'hoy')->assertSee('Antes Bs 0,00 · 19 oct 2026')->assertDontSee('Subió');
    enElReporte('2026-10-21 10:00');
    ventaReporte($this, '1', ['metodo' => 'efectivo']);
    Livewire::test(Panel::class)->call('elegirRango', 'hoy')->assertSee('Antes Bs 100,00 · 20 oct 2026')->assertDontSee('Bajó');
    Livewire::test(Panel::class)->call('elegirRango', 'ayer')->assertSee('Antes Bs 0,00 · 19 oct 2026')->assertDontSee('Subió');
});

test('each collections card opens its own list and an installment is counted once, on its day', function () {
    enElReporte('2026-10-19 10:00');
    $contado = ventaReporte($this, '1', ['metodo' => 'electronico']);                                                          // 20 electrónico
    $credito = ventaReporte($this, '10', ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '50'], $this->carlos);   // 50 efectivo
    enElReporte('2026-10-20 10:00');
    app(RegistrarAbono::class)->ejecutar($this->admin, $credito, ['sucursal_id' => $this->matriz->id, 'metodo' => 'mixto', 'monto' => null,
        'efectivo' => '10', 'electronico' => '20', 'nota' => null, 'externo' => true, 'clave' => (string) Str::uuid()]);

    $panel = Livewire::test(Panel::class)->set('pestana', 'cobros');
    expect($panel->viewData('cobros'))->toMatchArray(['total' => '100.00', 'efectivo' => '60.00', 'electronico' => '40.00'])
        ->and($panel->viewData('deCreditos'))->toBe('30.00')
        ->and($panel->viewData('filas')->total())->toBe(3);

    expect($panel->set('medio', 'efectivo')->viewData('filas')->total())->toBe(2)
        ->and($panel->set('medio', 'electronico')->viewData('filas')->total())->toBe(2)
        ->and($panel->set('medio', 'creditos')->viewData('filas')->total())->toBe(1);
    $panel->assertSee('Abonos de créditos')->assertSee($credito->codigo())->assertDontSee($contado->codigo())
        ->assertSeeHtml('aria-pressed="true"');

    $csv = csvReporte($panel->viewData('filtrosCsv'));
    expect($panel->viewData('filtrosCsv'))->toMatchArray(['pestana' => 'cobros', 'medio' => 'creditos'])
        ->and($csv)->toContain(';10.00;20.00;30.00')->not->toContain('Cuota inicial')->and(substr_count($csv, "\n"))->toBe(2);

    // El día del crédito no cuenta el abono del martes.
    expect($panel->call('elegirRango', 'ayer')->viewData('deCreditos'))->toBe('0.00');
});

test('the inventory cards count exactly what their lists show', function () {
    $pan = productoDe($this->empresa, ['nombre' => 'Pan', 'stock_minimo' => '10']);
    $queso = productoDe($this->empresa, ['nombre' => 'Queso', 'stock_minimo' => '0']);
    productoDe($this->empresa, ['nombre' => 'Nunca comprado', 'stock_minimo' => '5']);
    cargarStock($this->admin, $this->matriz, $pan, '4');
    cargarStock($this->admin, $this->matriz, $queso, '1');
    confirmarVenta($this->admin, crearPedido($this->admin, $this->matriz, [['producto_id' => $queso->id, 'cantidad' => '1']]), ['metodo' => 'efectivo']);

    $panel = Livewire::withQueryParams(['pestana' => 'inventario'])->test(Panel::class);

    foreach ([null, $this->matriz, $this->norte] as $sucursal) {
        $panel->set('sucursal', (string) $sucursal?->id);

        foreach (['todo', 'reponer', 'agotados'] as $vista) {
            $panel->set('existencias', $vista);
            expect($panel->viewData('inventario')[$vista])->toBe($panel->viewData('filas')->total(), "{$sucursal?->nombre} {$vista}");
        }
    }

    // Pan: 4 de 10, faltan 6. Queso: agotado y sin mínimo, solo figura en «Sin stock». Norte no maneja nada.
    expect($panel->viewData('inventario'))->toBe(['todo' => 4, 'reponer' => 0, 'agotados' => 0]);
    $panel->set('sucursal', '')->set('existencias', 'reponer')->assertSee('Faltan')->assertSeeHtml('<b>6</b>')->assertSeeHtml('width:40%')->assertSee('Pan')->assertDontSee('Queso')
        ->set('existencias', 'agotados')->assertSee('Queso')->assertSee('Sin mínimo')->assertDontSee('Nunca comprado')->assertDontSee('Leche 1L');

    $csv = csvReporte(['pestana' => 'inventario', 'ver' => 'reponer']);
    expect($csv)->toContain('Faltan')->toMatch('/Pan.*;4\.000;[^;]*;10\.000;6\.000;/')
        ->and(csvReporte(['pestana' => 'inventario', 'ver' => 'agotados']))->toContain('Queso')->not->toContain('Pan')
        ->and(csvReporte(['pestana' => 'inventario']))->toContain('Leche 1L')->not->toContain('Faltan');
});

test('the credit cards separate what is overdue, what is due this week and what each client owes', function () {
    enElReporte('2026-10-01 10:00');
    $credito = ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '0'];
    $vencida = ventaReporte($this, '1', $credito, $this->carlos, '2026-10-10');      // 20
    $semana = ventaReporte($this, '2', $credito, $this->carlos, '2026-10-27');       // 40, justo a los 7 días
    $lejos = ventaReporte($this, '3', $credito, $this->diana, '2026-10-28');         // 60
    enElReporte('2026-10-20 10:00');

    $panel = Livewire::withQueryParams(['pestana' => 'creditos'])->test(Panel::class)
        ->assertSee($vencida->codigo())->assertSee($semana->codigo())->assertSee($lejos->codigo())->assertSee('hace 10 días')->assertSee('en 7 días');
    expect($panel->viewData('creditos'))->toMatchArray(['pendiente' => '120.00', 'vencido' => '20.00', 'clientes' => 2])
        ->and($panel->viewData('vencenSemana'))->toBe(1);

    $panel->set('saldos', 'vencidos')->assertSee($vencida->codigo())->assertDontSee($semana->codigo())->assertDontSee($lejos->codigo())
        ->set('saldos', 'semana')->assertSee($semana->codigo())->assertDontSee($vencida->codigo())->assertDontSee($lejos->codigo())
        ->set('saldos', 'clientes')->assertSeeHtmlInOrder(['Carlos Mendoza', 'Diana Flores'])->assertDontSee($lejos->codigo());

    expect(csvReporte(['pestana' => 'creditos', 'saldos' => 'vencidos']))->toContain($vencida->codigo())->not->toContain($semana->codigo())
        ->and(csvReporte(['pestana' => 'creditos', 'saldos' => 'semana']))->toContain($semana->codigo())->not->toContain($lejos->codigo())
        ->and(csvReporte(['pestana' => 'creditos', 'saldos' => 'clientes']))->toContain('Diana Flores')->not->toContain($lejos->codigo());
});

test('the notices show only when there is something to check, and only to whoever may see it', function () {
    enElReporte('2026-10-05 08:00');
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->matriz->cajaPrincipal(), '100.00');
    [$categoria, $proveedor] = [new CategoriaEgreso(['nombre' => 'Alquiler']), new Proveedor(['nombre' => 'Dueño del local'])];
    $categoria->save();
    $proveedor->save();
    app(RegistrarEgreso::class)->ejecutar($this->admin, ['sucursal_id' => $this->matriz->id, 'categoria_id' => $categoria->id,
        'descripcion' => 'Alquiler', 'proveedor_id' => $proveedor->id, 'monto' => '700', 'condicion' => 'pendiente',
        'vencimiento' => '2026-10-10', 'metodo' => null, 'externo' => true, 'clave' => (string) Str::uuid()]);
    $cobros = fn () => Livewire::withQueryParams(['pestana' => 'cobros'])->test(Panel::class);
    $creditos = fn () => Livewire::withQueryParams(['pestana' => 'creditos'])->test(Panel::class);
    $cobros()->assertDontSeeHtml('data-test="aviso-cierres"');
    $creditos()->assertDontSeeHtml('data-test="aviso-deuda"');

    enElReporte('2026-10-05 20:00');
    app(CerrarTurnoCaja::class)->ejecutar($this->admin, $turno, '95.00', 'Faltó cambio');
    enElReporte('2026-10-20 10:00');
    $cobros()->assertSee('1 cierre de caja no cuadró')->assertSee('Con faltante: 1');
    $creditos()->assertSee('Debes Bs 700,00 a proveedores con la fecha vencida')
        ->assertSeeHtml(e(route('cuentas-pagar.index', ['estado' => 'vencidas'])));
    $cobros()->set('sucursal', (string) $this->matriz->id)
        ->assertSeeHtml(e(route('caja', ['sucursal' => $this->matriz->id, 'periodo' => 'mes', 'fecha' => '2026-10-20'])));

    // Otro período u otra sucursal, sin aviso; y sin el permiso no se entera.
    $cobros()->call('elegirRango', 'hoy')->assertDontSeeHtml('data-test="aviso-cierres"');
    $cobros()->set('sucursal', (string) $this->norte->id)->assertDontSeeHtml('data-test="aviso-cierres"');
    $vendedora = User::factory()->vendedor($this->matriz)->create(['rol_id' => rolPorDefecto($this->empresa, Rol::PLANTILLA_VENDEDOR)]);
    darExtras($vendedora, Permiso::ReportesVer);
    $this->actingAs($vendedora);
    $cobros()->assertSee('Total cobrado')->assertDontSeeHtml('data-test="aviso-cierres"');
    $creditos()->assertSee('Por cobrar')->assertDontSeeHtml('data-test="aviso-deuda"');
});

test('the cards never count another company nor a branch the user does not have', function () {
    enElReporte('2026-10-20 10:00');
    ventaReporte($this, '5', ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '30'], $this->carlos, '2026-10-22');

    [$otra, $adminB] = empresaConAdministrador(['nombre' => 'Empresa B']);
    $this->actingAs($adminB);
    Sucursal::factory()->create(['empresa_id' => $otra->id]);
    $panel = Livewire::withQueryParams(['sucursal' => (string) $this->matriz->id])->test(Panel::class);
    expect($panel->viewData('ventas')['valor_vendido'])->toBe('0.00')
        ->and($panel->set('pestana', 'cobros')->viewData('cobros')['total'])->toBe('0.00')
        ->and($panel->viewData('deCreditos'))->toBe('0.00')
        ->and($panel->set('pestana', 'inventario')->viewData('inventario'))->toBe(['todo' => 0, 'reponer' => 0, 'agotados' => 0])
        ->and($panel->set('pestana', 'creditos')->viewData('creditos')['pendiente'])->toBe('0.00')
        ->and($panel->viewData('vencenSemana'))->toBe(0);

    // La vendedora de Norte pide Casa Matriz: recibe solo lo suyo.
    $vendedora = User::factory()->vendedor($this->norte)->create(['rol_id' => rolPorDefecto($this->empresa, Rol::PLANTILLA_VENDEDOR)]);
    darExtras($vendedora, Permiso::ReportesVer);
    $this->actingAs($vendedora);
    $panel = Livewire::withQueryParams(['pestana' => 'creditos', 'sucursal' => (string) $this->matriz->id])->test(Panel::class);
    expect($panel->viewData('creditos')['pendiente'])->toBe('0.00')->and($panel->viewData('vencenSemana'))->toBe(0);
});
