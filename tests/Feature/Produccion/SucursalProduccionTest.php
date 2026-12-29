<?php

use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Produccion\Actions\AnularOrden;
use App\Domain\Produccion\Actions\AprobarOrden;
use App\Domain\Produccion\Actions\EmitirOrden;
use App\Domain\Produccion\Actions\FinalizarOrden;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Produccion\Actions\GuardarReceta;
use App\Domain\Produccion\Actions\RegistrarEnvasado;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Enums\Capacidad;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Livewire\Inventario\TrazabilidadLote;
use App\Livewire\Produccion\EnvasadoDetalle;
use App\Livewire\Produccion\EnvasadoFormulario;
use App\Livewire\Produccion\Envasados;
use App\Livewire\Produccion\MateriasPrimas;
use App\Livewire\Produccion\OrdenDetalle;
use App\Livewire\Produccion\Ordenes;
use App\Livewire\Produccion\OrdenFinalizar;
use App\Livewire\Produccion\OrdenFormulario;
use App\Livewire\Produccion\Reportes;
use App\Models\Auditoria;
use App\Models\Envasado;
use App\Models\Lote;
use App\Models\OrdenProduccion;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * Alcance de sucursal en Producción (ESPECIFICACION_PERMISOS.md § 6.2, decisión del propietario del 29/12/2026): quien
 * tiene «Producción» sin «Trabajar en todas las sucursales» solo ve y opera lo de su sucursal. Receta: 10 L de
 * limpiador = 10 kg de soda. Casa Matriz (la del empleado) empieza con 100 kg de soda y Norte con 200 kg.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->matriz = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $unidad = function (string $nombre, string $abreviatura, bool $decimales): UnidadMedida {
        $unidad = new UnidadMedida(['nombre' => $nombre, 'abreviatura' => $abreviatura, 'admite_decimales' => $decimales, 'unidad_medida_sin' => 57]);
        $unidad->empresa_id = $this->empresa->id;
        $unidad->save();

        return $unidad;
    };
    $this->litro = $unidad('Litro', 'L', true);
    $this->und = $unidad('Unidad', 'und.', false);
    $this->actingAs($this->admin);
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::Produccion]);

    $this->limpiador = Producto::factory()->enUnidad($this->litro)->porMedida()->create(['nombre' => 'Limpiador', 'controla_vencimiento' => true]);
    $this->soda = app(GuardarMateriaPrima::class)->crear($this->admin, [
        'nombre' => 'Soda', 'unidad_medida_id' => $unidad('Kilogramo', 'kg', true)->id, 'controla_vencimiento' => false, 'costo_inicial' => '12', 'stock_minimo' => '500',
    ]);
    app(GuardarReceta::class)->ejecutar($this->admin, [
        'producto_id' => $this->limpiador->id, 'cantidad_base' => '10', 'nota' => null, 'version' => null,
        'lineas' => [['producto_id' => $this->soda->id, 'cantidad' => '10']],
    ]);
    cargarStock($this->admin, $this->matriz, $this->soda, '100');
    cargarStock($this->admin, $this->norte, $this->soda, '200');

    $this->empleado = darExtras(User::factory()->vendedor($this->matriz)->create(), Permiso::ProduccionGestionar);
    $this->itinerante = darExtras(User::factory()->vendedor($this->matriz)->create(), Permiso::ProduccionGestionar, Permiso::SucursalesTodas);
});

function sprOrden(object $t, Sucursal $sucursal, string $cantidad = '10', EstadoOrdenProduccion $hasta = EstadoOrdenProduccion::Emitida): OrdenProduccion
{
    $t->actingAs($t->admin);
    $orden = app(EmitirOrden::class)->emitir($t->admin, [
        'producto_id' => $t->limpiador->id, 'sucursal_id' => $sucursal->id, 'cantidad' => $cantidad,
        'fecha_programada' => '2027-01-10', 'nota' => null, 'clave' => (string) Str::uuid(),
    ]);

    if ($hasta !== EstadoOrdenProduccion::Emitida) {
        $orden = app(AprobarOrden::class)->ejecutar($t->admin, $orden);
    }

    return $hasta === EstadoOrdenProduccion::Finalizada
        ? app(FinalizarOrden::class)->ejecutar($t->admin, $orden, ['cantidad_obtenida' => $cantidad, 'consumos' => [$t->soda->id => $cantidad], 'vencimiento' => '31/12/2029'])
        : $orden;
}

/** Envasa 2 botellas de 1 L del lote de una orden finalizada en su sucursal. */
function sprEnvasado(object $t, OrdenProduccion $orden): Envasado
{
    $t->actingAs($t->admin);

    if (! isset($t->presentacion)) {
        $t->botella = app(GuardarMateriaPrima::class)->crear($t->admin, ['nombre' => 'Botella', 'unidad_medida_id' => $t->und->id, 'controla_vencimiento' => false, 'costo_inicial' => '1']);
        $ficha = Producto::factory()->enUnidad($t->litro)->create(['nombre' => 'Limpiador botella', 'contenido' => '1', 'controla_vencimiento' => true])->fresh();
        $t->presentacion = app(GuardarProducto::class)->actualizar($t->admin, $ficha, [
            'nombre' => $ficha->nombre, 'contenido' => $ficha->contenido, 'tipo_venta' => $ficha->tipo_venta, 'unidad_medida_id' => $ficha->unidad_medida_id,
            'precio_consumidor' => $ficha->precio_consumidor, 'stock_minimo' => '0', 'clase' => $ficha->clase, 'controla_stock' => true, 'controla_vencimiento' => true,
            'presentacion' => ['granel_id' => (string) $t->limpiador->id, 'granel_por_unidad' => '1', 'envases' => [['producto_id' => $t->botella->id, 'cantidad' => '1']]],
        ]);
    }

    cargarStock($t->admin, Sucursal::query()->findOrFail($orden->sucursal_id), $t->botella, '5');

    return app(RegistrarEnvasado::class)->ejecutar($t->admin, [
        'sucursal_id' => $orden->sucursal_id, 'granel_id' => $t->limpiador->id, 'lote_id' => $orden->lote_id, 'unidades' => [$t->presentacion->id => '2'],
        'granel_real' => '2', 'envases' => [$t->botella->id => '2'], 'nota' => null, 'clave' => (string) Str::uuid(),
    ]);
}

test('the lists of orders and packagings show only the own branch; the rest of the company is unchanged for whoever works in all', function () {
    $propia = sprOrden($this, $this->matriz, '10', EstadoOrdenProduccion::Finalizada);
    $ajena = sprOrden($this, $this->norte, '20', EstadoOrdenProduccion::Finalizada);
    $envPropio = sprEnvasado($this, $propia);
    $envAjeno = sprEnvasado($this, $ajena);

    $this->actingAs($this->empleado);
    Livewire::withQueryParams(['estado' => 'todas'])->test(Ordenes::class)
        ->assertSee($propia->codigo())->assertDontSee($ajena->codigo())->assertDontSee('Norte')
        // Tampoco buscándola por su número.
        ->set('buscar', $ajena->codigo())->assertDontSee('Norte')->assertViewHas('ordenes', fn ($o) => $o->total() === 0);
    Livewire::withQueryParams([])->test(Envasados::class)
        ->assertSee($envPropio->codigo())->assertDontSee($envAjeno->codigo())->assertDontSee('Norte')
        ->set('buscar', $envAjeno->codigo())->assertViewHas('envasados', fn ($e) => $e->total() === 0);

    foreach ([$this->admin, $this->itinerante] as $usuario) {
        $this->actingAs($usuario);
        Livewire::withQueryParams(['estado' => 'todas'])->test(Ordenes::class)->assertSee($propia->codigo())->assertSee($ajena->codigo());
        Livewire::withQueryParams([])->test(Envasados::class)->assertSee($envPropio->codigo())->assertSee($envAjeno->codigo());
    }
});

test('typing the address of an order or packaging of another branch answers 403', function () {
    $emitida = sprOrden($this, $this->norte);
    $aprobada = sprOrden($this, $this->norte, '10', EstadoOrdenProduccion::Aprobada);
    $envasado = sprEnvasado($this, sprOrden($this, $this->norte, '10', EstadoOrdenProduccion::Finalizada));
    $rutas = [
        route('produccion.ordenes.ver', $emitida), route('produccion.ordenes.editar', $emitida),
        route('produccion.ordenes.finalizar', $aprobada), route('produccion.envasados.ver', $envasado),
    ];

    foreach ($rutas as $ruta) {
        $this->actingAs($this->empleado)->get($ruta)->assertForbidden();
        $this->actingAs($this->itinerante)->get($ruta)->assertOk();
        $this->actingAs($this->admin)->get($ruta)->assertOk();
    }

    // Lo de su sucursal, sí.
    $propia = sprOrden($this, $this->matriz);
    $propiaAprobada = sprOrden($this, $this->matriz, '10', EstadoOrdenProduccion::Aprobada);
    $this->actingAs($this->empleado);
    $this->get(route('produccion.ordenes.ver', $propia))->assertOk();
    $this->get(route('produccion.ordenes.editar', $propia))->assertOk();
    $this->get(route('produccion.ordenes.finalizar', $propiaAprobada))->assertOk();
});

test('the actions reject the orders of another branch and change nothing', function () {
    $emitida = sprOrden($this, $this->norte);
    $aprobada = sprOrden($this, $this->norte, '20', EstadoOrdenProduccion::Aprobada);
    $foto = fn (): array => [
        DB::table('ordenes_produccion')->orderBy('id')->get()->toJson(), DB::table('stock_niveles')->where('cantidad', '<>', 0)->orderBy('id')->get()->toJson(),
        DB::table('movimientos_stock')->count(), Auditoria::query()->count(),
    ];
    $antes = $foto();
    $this->actingAs($this->empleado);
    $intentos = [
        fn (OrdenProduccion $e, OrdenProduccion $a) => app(AprobarOrden::class)->ejecutar($this->empleado, $e),
        fn (OrdenProduccion $e, OrdenProduccion $a) => app(EmitirOrden::class)->editar($this->empleado, $e, ['sucursal_id' => $this->norte->id, 'cantidad' => '5', 'fecha_programada' => '2027-01-11']),
        fn (OrdenProduccion $e, OrdenProduccion $a) => app(AnularOrden::class)->ejecutar($this->empleado, $e, 'Intento ajeno'),
        fn (OrdenProduccion $e, OrdenProduccion $a) => app(AnularOrden::class)->ejecutar($this->empleado, $a, 'Intento ajeno'),
        fn (OrdenProduccion $e, OrdenProduccion $a) => app(FinalizarOrden::class)->ejecutar($this->empleado, $a, ['cantidad_obtenida' => '20', 'consumos' => [$this->soda->id => '20'], 'vencimiento' => '31/12/2029']),
    ];

    foreach ($intentos as $intento) {
        expect(fn () => $intento($emitida->fresh(), $aprobada->fresh()))->toThrow(AuthorizationException::class);
        // Pasó a otra sucursal después de abrirla: se vuelve a revisar con la orden bloqueada.
        $vieja = fn (OrdenProduccion $o): OrdenProduccion => tap($o->fresh(), fn (OrdenProduccion $f) => $f->sucursal_id = $this->matriz->id);
        expect(fn () => $intento($vieja($emitida), $vieja($aprobada)))->toThrow(AuthorizationException::class);
    }

    expect($foto())->toBe($antes);
});

test('the employee emits, edits, approves, finishes and annuls in the own branch even if the request sends another', function () {
    $this->actingAs($this->empleado);
    Livewire::withQueryParams(['producto' => (string) $this->limpiador->id])->test(OrdenFormulario::class)
        ->assertSet('sucursal_id', (string) $this->matriz->id)
        ->set('sucursal_id', (string) $this->norte->id)->set('cantidad', '10')->call('guardar')->assertHasNoErrors();
    $orden = OrdenProduccion::query()->sole();
    expect($orden->sucursal_id)->toBe($this->matriz->id);

    Livewire::withQueryParams([])->test(OrdenFormulario::class, ['orden' => $orden])
        ->set('sucursal_id', (string) $this->norte->id)->set('cantidad', '20')->call('guardar')->assertHasNoErrors();
    expect($orden->refresh()->sucursal_id)->toBe($this->matriz->id)->and($orden->cantidad_planificada)->toBe('20.000');

    Livewire::test(OrdenDetalle::class, ['orden' => $orden])->call('aprobar')->assertHasNoErrors();
    Livewire::test(OrdenFinalizar::class, ['orden' => $orden->refresh()])->set('vencimiento', '31/12/2029')->call('finalizar')->assertHasNoErrors();
    expect($orden->refresh()->estado)->toBe(EstadoOrdenProduccion::Finalizada)
        ->and(stockDe($this->matriz, $this->soda))->toBe('80.000')->and(stockDe($this->norte, $this->soda))->toBe('200.000')
        ->and(stockDe($this->matriz, $this->limpiador))->toBe('20.000');

    $otra = sprOrden($this, $this->matriz);
    $this->actingAs($this->empleado);
    Livewire::test(OrdenDetalle::class, ['orden' => $otra])->set('motivo', 'Ya no se produce')->call('anular')->assertHasNoErrors();
    expect($otra->refresh()->estado)->toBe(EstadoOrdenProduccion::Anulada);

    // Un envasado de otra sucursal: el formulario solo ofrece la suya y sus lotes.
    $lejos = sprOrden($this, $this->norte, '10', EstadoOrdenProduccion::Finalizada);
    $this->actingAs($this->empleado);
    Livewire::test(EnvasadoFormulario::class)->assertDontSee('Norte')->set('sucursal_id', (string) $this->norte->id)->assertDontSee($lejos->codigo());
});

test('an open screen stops working when the order moves to another branch, and its id cannot be swapped', function () {
    $orden = sprOrden($this, $this->matriz);
    $aprobada = sprOrden($this, $this->matriz, '10', EstadoOrdenProduccion::Aprobada);
    $ajena = sprOrden($this, $this->norte);
    $envasado = sprEnvasado($this, sprOrden($this, $this->matriz, '10', EstadoOrdenProduccion::Finalizada));
    $this->actingAs($this->empleado);
    $pantallas = [
        [Livewire::test(OrdenDetalle::class, ['orden' => $orden]), 'aprobar', 'ordenId'],
        [Livewire::test(OrdenDetalle::class, ['orden' => $orden])->set('motivo', 'Ya no se produce'), 'anular', 'ordenId'],
        [Livewire::test(OrdenFormulario::class, ['orden' => $orden]), 'guardar', 'ordenId'],
        [Livewire::test(OrdenFinalizar::class, ['orden' => $aprobada])->set('vencimiento', '31/12/2029'), 'finalizar', 'ordenId'],
        [Livewire::test(EnvasadoDetalle::class, ['envasado' => $envasado]), '$refresh', 'envasadoId'],
    ];

    foreach ($pantallas as [$pantalla, , $id]) {
        expect(fn () => $pantalla->set($id, $ajena->id))->toThrow(CannotUpdateLockedPropertyException::class);
    }

    DB::table('ordenes_produccion')->whereIn('id', [$orden->id, $aprobada->id])->update(['sucursal_id' => $this->norte->id]);
    DB::table('envasados')->where('id', $envasado->id)->update(['sucursal_id' => $this->norte->id]);

    foreach ($pantallas as [$pantalla, $accion]) {
        $pantalla->call($accion)->assertForbidden();
    }

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Emitida)->and($aprobada->fresh()->estado)->toBe(EstadoOrdenProduccion::Aprobada);
});

test('the production reports and their CSV give only the own branch, whatever branch the request asks for', function () {
    sprOrden($this, $this->matriz, '10', EstadoOrdenProduccion::Finalizada);
    $ajena = sprOrden($this, $this->norte, '30', EstadoOrdenProduccion::Finalizada);
    $csv = fn (array $filtros): string => $this->get(route('produccion.reportes.exportar', $filtros))->assertOk()->streamedContent();

    $this->actingAs($this->empleado);
    Livewire::withQueryParams(['pestana' => 'ordenes', 'sucursal' => (string) $this->norte->id])->test(Reportes::class)
        ->assertSet('sucursal', (string) $this->matriz->id)->assertDontSee($ajena->codigo())->assertViewHas('resumen', fn (array $r) => $r['ordenes'] === 1)
        ->set('sucursal', '')->assertDontSee($ajena->codigo())->assertViewHas('resumen', fn (array $r) => $r['ordenes'] === 1);

    foreach ([[], ['sucursal' => $this->norte->id], ['sucursal' => 'x']] as $pedido) {
        expect($csv($pedido + ['pestana' => 'ordenes']))->toContain('OP-0001')->not->toContain($ajena->codigo())
            ->and($csv($pedido))->toContain('10.000')->not->toContain('30.000')->not->toContain('40.000')
            ->and($csv($pedido + ['pestana' => 'materias']))->toContain('10.000')->not->toContain('30.000')->not->toContain('40.000');
    }

    foreach ([$this->admin, $this->itinerante] as $usuario) {
        $this->actingAs($usuario);
        expect($csv(['pestana' => 'ordenes']))->toContain('OP-0001')->toContain($ajena->codigo())
            ->and($csv(['sucursal' => $this->norte->id]))->toContain('30.000')->not->toContain('40.000')
            ->and($csv([]))->toContain('40.000');
    }
});

test('raw materials and the purchase suggestion use the stock of the own branch', function () {
    $this->actingAs($this->empleado);
    Livewire::withQueryParams(['sucursal' => (string) $this->norte->id])->test(MateriasPrimas::class)
        ->assertViewHas('sucursalVista', fn (Sucursal $s) => $s->is($this->matriz))
        ->set('sucursal', (string) $this->norte->id)->assertViewHas('sucursalVista', fn (Sucursal $s) => $s->is($this->matriz));
    $csv = fn (): string => $this->get(route('produccion.sugerencia.exportar', ['sucursal' => $this->norte->id]))->assertOk()->streamedContent();
    expect($csv())->toContain('Casa Matriz')->toContain('100.000')->not->toContain('Norte')->not->toContain('200.000');

    $this->actingAs($this->itinerante);
    expect($csv())->toContain('Norte')->toContain('200.000');
});

test('the lot history links only the orders and packagings the user can open', function () {
    $orden = sprOrden($this, $this->norte, '10', EstadoOrdenProduccion::Finalizada);
    $envasado = sprEnvasado($this, $orden);
    $lote = Lote::query()->findOrFail($orden->lote_id);
    $enlaces = [route('produccion.ordenes.ver', $orden->id), route('produccion.envasados.ver', $envasado->id)];
    darExtras($this->empleado, Permiso::InventarioVencimientos);

    $this->actingAs($this->empleado->fresh());
    $pantalla = Livewire::test(TrazabilidadLote::class, ['lote' => $lote]);
    $this->actingAs($this->admin);
    $completa = Livewire::test(TrazabilidadLote::class, ['lote' => $lote]);

    foreach ($enlaces as $enlace) {
        $pantalla->assertDontSeeHtml('href="'.$enlace.'"');
        $completa->assertSeeHtml('href="'.$enlace.'"');
    }
});
