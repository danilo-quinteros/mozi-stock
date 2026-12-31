<?php

use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Inventario\Actions\CorregirStockNegativo;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\Actions\RegistrarTraspaso;
use App\Domain\Inventario\Consultas\StockNegativo;
use App\Domain\Produccion\Actions\AnularOrden;
use App\Domain\Produccion\Actions\AprobarOrden;
use App\Domain\Produccion\Actions\EmitirOrden;
use App\Domain\Produccion\Actions\FinalizarOrden;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Produccion\Actions\GuardarReceta;
use App\Domain\Produccion\Actions\RegistrarEnvasado;
use App\Domain\Produccion\CostoPromedio;
use App\Domain\Produccion\CostosPendientes;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Domain\Tenancy\Actions\CambiarProducirSinStock;
use App\Enums\Capacidad;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Livewire\Empresa\Configuracion;
use App\Livewire\Inventario\TrazabilidadLote;
use App\Livewire\Produccion\EnvasadoFormulario;
use App\Livewire\Produccion\MateriaPrimaFormulario;
use App\Livewire\Produccion\MateriasPrimas;
use App\Livewire\Produccion\OrdenDetalle;
use App\Livewire\Produccion\OrdenFinalizar;
use App\Livewire\Produccion\OrdenFormulario;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\Envasado;
use App\Models\Lote;
use App\Models\OrdenProduccion;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Producir sin stock registrado y costo obligatorio (decisión del propietario, 29/12/2026). Receta del limpiador:
 * 10 L = 10 kg de soda (sin lote, hay 4 a Bs 12) + 5 kg de fragancia (con lote, hay 3 en F-1 a Bs 80).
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
    $this->kg = $unidad('Kilogramo', 'kg', true);
    $this->und = $unidad('Unidad', 'und.', false);
    $proveedor = new Proveedor(['nombre' => 'Químicos del Oriente']);
    $proveedor->empresa_id = $this->empresa->id;
    $proveedor->save();
    $this->actingAs($this->admin);
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::Produccion]);
    $this->empresa->refresh();

    $this->limpiador = Producto::factory()->enUnidad($this->litro)->porMedida()->create(['nombre' => 'Limpiador', 'controla_vencimiento' => true]);
    $this->soda = pssMateria($this->admin, $this->kg, 'Soda');
    $this->fragancia = pssMateria($this->admin, $this->kg, 'Fragancia', true);
    app(GuardarReceta::class)->ejecutar($this->admin, [
        'producto_id' => $this->limpiador->id, 'cantidad_base' => '10', 'nota' => null, 'version' => null,
        'lineas' => [['producto_id' => $this->soda->id, 'cantidad' => '10'], ['producto_id' => $this->fragancia->id, 'cantidad' => '5']],
    ]);
    pssComprar($this->admin, $this->matriz, [
        ['producto_id' => $this->soda->id, 'cantidad' => '4', 'costo' => '12'],
        ['producto_id' => $this->fragancia->id, 'cantidad' => '3', 'costo' => '80', 'lote' => 'F-1', 'vencimiento' => '31/12/2028'],
    ]);
});

function pssMateria(User $admin, UnidadMedida $unidad, string $nombre, bool $lote = false, array $extra = []): Producto
{
    return app(GuardarMateriaPrima::class)->crear($admin, $extra + ['nombre' => $nombre, 'unidad_medida_id' => $unidad->id, 'controla_vencimiento' => $lote]);
}

/**
 * @param  list<array<string, string|int>>  $lineas
 */
function pssComprar(User $admin, Sucursal $sucursal, array $lineas): void
{
    app(RegistrarCompra::class)->ejecutar($admin, [
        'sucursal_id' => $sucursal->id, 'proveedor_id' => Proveedor::query()->orderBy('id')->value('id'), 'referencia' => null,
        'lineas' => $lineas, 'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
}

function pssPermitir(Empresa $empresa, bool $permitir = true): void
{
    $empresa->forceFill(['producir_sin_stock' => $permitir])->save();
}

function pssOrden(User $actor, Producto $producto, Sucursal $sucursal, string $cantidad = '10'): OrdenProduccion
{
    return app(EmitirOrden::class)->emitir($actor, [
        'producto_id' => $producto->id, 'sucursal_id' => $sucursal->id, 'cantidad' => $cantidad,
        'fecha_programada' => '2027-01-10', 'nota' => null, 'clave' => (string) Str::uuid(),
    ]);
}

/**
 * Saldo por lote del producto en la sucursal: número (o «sin lote») => cantidad, solo los distintos de cero.
 *
 * @return array<string, string>
 */
function pssLotes(Producto $producto, Sucursal $sucursal): array
{
    return DB::table('stock_lotes as sl')->join('lotes as l', 'l.id', '=', 'sl.lote_id')
        ->where('sl.producto_id', $producto->id)->where('sl.sucursal_id', $sucursal->id)->where('sl.cantidad', '<>', 0)->orderBy('l.id')
        ->get(['l.numero', 'sl.cantidad'])->mapWithKeys(fn ($f): array => [$f->numero ?? 'sin lote' => (string) $f->cantidad])->all();
}

/** El total de cada producto con lote es la suma de sus lotes y ningún lote con número baja de cero. */
function pssCuadra(): void
{
    $sumas = DB::table('stock_lotes')->groupBy('sucursal_id', 'producto_id')->selectRaw('sucursal_id, producto_id, SUM(cantidad) AS suma')->get();

    foreach ($sumas as $fila) {
        expect((string) DB::table('stock_niveles')->where('sucursal_id', $fila->sucursal_id)->where('producto_id', $fila->producto_id)->value('cantidad'))->toBe((string) $fila->suma);
    }

    expect(DB::table('stock_lotes as sl')->join('lotes as l', 'l.id', '=', 'sl.lote_id')->where('l.es_regularizacion', false)->where('sl.cantidad', '<', 0)->count())->toBe(0);

    // El libro por lote también: el último saldo de cada lote es su saldo actual.
    foreach (DB::table('stock_lotes')->get() as $saldo) {
        $suma = DB::table('movimientos_stock_lotes')->where('lote_id', $saldo->lote_id)->where('sucursal_id', $saldo->sucursal_id)->sum('cantidad');
        expect(bccomp((string) $suma, (string) $saldo->cantidad, 3))->toBe(0);
    }
}

/**
 * @return array<string, list<string>>
 */
function pssErrores(callable $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('the switch is off by default, separate from sales, audited, and only shown with Producción', function () {
    expect($this->empresa->fresh())->producir_sin_stock->toBeFalse()->vender_sin_stock->toBeFalse();

    $pantalla = Livewire::test(Configuracion::class)->assertSee('Permitir producir sin stock registrado')
        ->call('cambiarProducirSinStock', true)->assertSee('Ahora se puede producir sin stock registrado')
        ->call('cambiarProducirSinStock', true);

    expect($this->empresa->fresh())->producir_sin_stock->toBeTrue()->vender_sin_stock->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'empresa.producir_sin_stock')->count())->toBe(1);
    $pantalla->call('cambiarProducirSinStock', false);
    expect($this->empresa->fresh()->producir_sin_stock)->toBeFalse();

    $gestor = darExtras(User::factory()->vendedor($this->matriz)->create(), Permiso::ProduccionGestionar);
    expect(fn () => app(CambiarProducirSinStock::class)->ejecutar($gestor, $this->empresa, true))->toThrow(AuthorizationException::class);

    [$otra, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    Livewire::test(Configuracion::class)->assertDontSee('Permitir producir sin stock registrado');
    expect(fn () => app(CambiarProducirSinStock::class)->ejecutar($adminB, $this->empresa, true))->toThrow(AuthorizationException::class);
});

test('without the switch, or without authorizing every short material, approving saves nothing', function () {
    $orden = pssOrden($this->admin, $this->limpiador, $this->matriz);
    $todos = [$this->soda->id, $this->fragancia->id];
    $aprobar = fn (array $datos): string => implode(' ', pssErrores(fn () => app(AprobarOrden::class)->ejecutar($this->admin, $orden, $datos))['lineas'] ?? []);

    expect($aprobar(['sin_stock' => $todos]))->toContain('Soda: stock disponible 4')->toContain('Fragancia: stock disponible 3');

    // El interruptor de ventas no sirve para producir.
    $this->empresa->forceFill(['vender_sin_stock' => true])->save();
    expect($aprobar(['sin_stock' => $todos]))->toContain('No hay stock suficiente');

    pssPermitir($this->empresa);
    expect($aprobar([]))->toContain('Soda')->toContain('Fragancia')
        ->and($aprobar(['sin_stock' => [$this->soda->id]]))->not->toContain('Soda')->toContain('Fragancia: stock disponible 3')
        ->and($aprobar(['sin_stock' => [$this->fragancia->id, 999999, 'x']]))->toContain('Soda')->not->toContain('Fragancia')
        ->and($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Emitida)
        ->and(stockDe($this->matriz, $this->soda))->toBe('4.000')
        ->and(pssLotes($this->fragancia, $this->matriz))->toBe(['F-1' => '3.000'])
        ->and(DB::table('operaciones_inventario')->where('tipo', 'produccion')->count())->toBe(0);
});

test('authorized materials go below zero: with lot, first the lots and the rest stays «Sin lote»; it is audited and idempotent', function () {
    pssPermitir($this->empresa);
    $orden = pssOrden($this->admin, $this->limpiador, $this->matriz);
    $datos = ['sin_stock' => [$this->soda->id, $this->fragancia->id]];
    app(AprobarOrden::class)->ejecutar($this->admin, $orden, $datos);
    app(AprobarOrden::class)->ejecutar($this->admin, $orden, $datos);

    expect(stockDe($this->matriz, $this->soda))->toBe('-6.000')
        ->and(stockDe($this->matriz, $this->fragancia))->toBe('-2.000')
        ->and(pssLotes($this->fragancia, $this->matriz))->toBe(['sin lote' => '-2.000'])
        ->and(DB::table('operaciones_inventario')->where('tipo', 'produccion')->count())->toBe(1);
    pssCuadra();

    $auditoria = Auditoria::query()->where('accion', 'orden_produccion.aprobada')->sole();
    expect($auditoria->usuario_id)->toBe($this->admin->id)
        ->and($auditoria->despues['sin_stock'])->toEqual([$this->soda->id => '-6.000', $this->fragancia->id => '-2.000'])
        ->and($orden->items()->get()->pluck('costo_unitario', 'producto_id')->map(fn ($c) => (string) $c)->all())
        ->toBe([$this->soda->id => '12.000000', $this->fragancia->id => '80.000000']);

    // Lo que alcanza no se anota como autorizado.
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->soda->id, 'cantidad' => '30', 'costo' => '12']]);
    $otra = app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz, '1'), $datos);
    expect(array_keys(Auditoria::query()->where('accion', 'orden_produccion.aprobada')->where('entidad_id', $otra->id)->sole()->despues['sin_stock']))->toBe([$this->fragancia->id]);
});

test('expired lots are never used: the shortage leaves them alone and they can still be written off', function () {
    pssPermitir($this->empresa);
    DB::table('lotes')->where('numero', 'F-1')->update(['vencimiento' => '2026-01-31']);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);

    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-1' => '3.000', 'sin lote' => '-5.000'])
        ->and(stockDe($this->matriz, $this->fragancia))->toBe('-2.000');

    app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'salida', 'motivo' => 'vencido', 'sucursal_id' => $this->matriz->id, 'nota' => 'Baja', 'clave' => (string) Str::uuid(),
        'lineas' => [['producto_id' => $this->fragancia->id, 'cantidad' => '3', 'lote_id' => Lote::query()->where('numero', 'F-1')->value('id')]],
    ]);

    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['sin lote' => '-5.000'])->and(stockDe($this->matriz, $this->fragancia))->toBe('-5.000');
    pssCuadra();
});

test('the next purchase covers what was used without stock, in parts if needed, and the lot traceability explains it', function () {
    pssPermitir($this->empresa);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    $comprar = fn (string $cantidad, string $lote) => pssComprar($this->admin, $this->matriz, [
        ['producto_id' => $this->fragancia->id, 'cantidad' => $cantidad, 'costo' => '90', 'lote' => $lote, 'vencimiento' => '31/12/2029'],
        ['producto_id' => $this->soda->id, 'cantidad' => '1', 'costo' => '12'],
    ]);

    // Faltaban 2: entra 0,5 y no queda nada en el lote.
    $comprar('0.5', 'F-2');
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['sin lote' => '-1.500'])->and(stockDe($this->matriz, $this->soda))->toBe('-5.000');

    $comprar('10', 'F-3');
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-3' => '8.500'])->and(stockDe($this->matriz, $this->fragancia))->toBe('8.500');
    pssCuadra();

    $lote = Lote::query()->where('numero', 'F-3')->sole();
    expect(DB::table('movimientos_stock_lotes')->where('lote_id', $lote->id)->orderBy('id')->get()->map(fn ($m) => [(string) $m->cantidad, (string) $m->saldo_posterior])->all())
        ->toBe([['10.000', '10.000'], ['-1.500', '8.500']]);
    Livewire::test(TrazabilidadLote::class, ['lote' => $lote])->assertSee('Cubre lo que ya había salido sin stock registrado')->assertSee('+10');

    // Ya saldado, la producción siguiente usa el lote como siempre.
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->soda->id, 'cantidad' => '20', 'costo' => '12']]);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz));
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-3' => '3.500']);
    pssCuadra();
});

test('a transfer from another branch also covers it; transfers and manual outputs of a negative material stay blocked', function () {
    pssPermitir($this->empresa);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    pssComprar($this->admin, $this->norte, [['producto_id' => $this->fragancia->id, 'cantidad' => '6', 'costo' => '80', 'lote' => 'N-1', 'vencimiento' => '31/12/2029']]);
    $traspasar = fn (Sucursal $de, Sucursal $a, Producto $producto, string $cantidad) => app(RegistrarTraspaso::class)->ejecutar($this->admin, [
        'sucursal_id' => $de->id, 'sucursal_destino_id' => $a->id, 'nota' => 'Reposición', 'lineas' => [$producto->id => $cantidad], 'clave' => (string) Str::uuid(),
    ]);

    expect(fn () => $traspasar($this->matriz, $this->norte, $this->soda, '1'))->toThrow(ValidationException::class, 'No hay stock suficiente')
        ->and(fn () => $traspasar($this->matriz, $this->norte, $this->fragancia, '1'))->toThrow(ValidationException::class, 'No hay stock suficiente');

    foreach ([$this->soda, $this->fragancia] as $producto) {
        expect(fn () => app(RegistrarAjuste::class)->ejecutar($this->admin, [
            'tipo' => 'salida', 'motivo' => 'producto_danado', 'sucursal_id' => $this->matriz->id, 'nota' => 'Prueba', 'lineas' => [$producto->id => '1'], 'clave' => (string) Str::uuid(),
        ]))->toThrow(ValidationException::class, 'No hay stock suficiente');
    }

    $traspasar($this->norte, $this->matriz, $this->fragancia, '5');
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['N-1' => '3.000'])
        ->and(pssLotes($this->fragancia, $this->norte))->toBe(['N-1' => '1.000']);
    pssCuadra();
});

test('annulling returns everything, and using less than planned first covers what was missing', function () {
    pssPermitir($this->empresa);
    $datos = ['sin_stock' => [$this->soda->id, $this->fragancia->id]];
    $orden = app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), $datos);
    app(AnularOrden::class)->ejecutar($this->admin, $orden, 'Se canceló');
    expect(stockDe($this->matriz, $this->soda))->toBe('4.000')->and(pssLotes($this->fragancia, $this->matriz))->toBe(['F-1' => '3.000']);
    pssCuadra();

    $orden = app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), $datos);
    app(FinalizarOrden::class)->ejecutar($this->admin, $orden->fresh(), [
        'cantidad_obtenida' => '10', 'consumos' => [$this->soda->id => '9', $this->fragancia->id => '2'], 'vencimiento' => '2029-01-31',
    ]);

    // De los 3 kg de fragancia que vuelven, 2 saldan «Sin lote» y 1 vuelve a F-1.
    expect(stockDe($this->matriz, $this->soda))->toBe('-5.000')->and(pssLotes($this->fragancia, $this->matriz))->toBe(['F-1' => '1.000'])
        // 9 × 12 + 2 × 80 = 268.
        ->and((string) $orden->fresh()->costo_total)->toBe('268.000000');
    pssCuadra();
});

test('finalizing with more than planned needs its own authorization', function () {
    pssPermitir($this->empresa);
    pssComprar($this->admin, $this->matriz, [
        ['producto_id' => $this->soda->id, 'cantidad' => '6', 'costo' => '12'],
        ['producto_id' => $this->fragancia->id, 'cantidad' => '2', 'costo' => '80', 'lote' => 'F-1', 'vencimiento' => '31/12/2028'],
    ]);
    $orden = app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz));

    Livewire::test(OrdenFinalizar::class, ['orden' => $orden->fresh()])
        ->assertDontSee('autorizo el stock negativo')
        ->set('vencimiento', '2029-01-31')
        ->set('consumos.'.$this->fragancia->id, '6.5')
        ->assertSee('Hay 0 → quedará en −1,5')->assertSee('autorizo el stock negativo')
        ->call('finalizar')->assertHasErrors('lineas')
        ->set('autorizoSinStock', true)
        ->call('finalizar')->assertHasNoErrors();

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Finalizada)
        ->and(pssLotes($this->fragancia, $this->matriz))->toBe(['sin lote' => '-1.500'])
        ->and(Auditoria::query()->where('accion', 'orden_produccion.finalizada')->sole()->despues['sin_stock'])->toEqual([$this->fragancia->id => '-1.500']);
    pssCuadra();
});

test('the approve window shows each balance, requires the authorization and asks again if another material runs short', function () {
    pssPermitir($this->empresa);
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->fragancia->id, 'cantidad' => '2', 'costo' => '80', 'lote' => 'F-1', 'vencimiento' => '31/12/2028']]);
    $orden = pssOrden($this->admin, $this->limpiador, $this->matriz);

    $pantalla = Livewire::test(OrdenDetalle::class, ['orden' => $orden])
        ->assertSee('Al aprobar podrás autorizar que queden en negativo')
        ->set('aprobando', true)
        ->assertSee('Hay 4 → quedará en −6')->assertSee('Bs 12,00 / kg')->assertSee('Bs 80,00 / kg')
        ->assertSee('Tengo estos materiales y autorizo el stock negativo')
        ->assertSeeHtml('disabled data-test="confirmar-aprobar"')
        ->assertSet('materialesSinStock', [$this->soda->id])
        ->set('autorizoSinStock', true)
        ->assertDontSeeHtml('disabled data-test="confirmar-aprobar"');

    // Otra persona da de baja la fragancia mientras la ventana está abierta: la autorización ya no cubre todo.
    app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'salida', 'motivo' => 'producto_danado', 'sucursal_id' => $this->matriz->id, 'nota' => 'Derrame', 'lineas' => [$this->fragancia->id => '4'], 'clave' => (string) Str::uuid(),
    ]);
    $pantalla->call('aprobar')->assertHasErrors('lineas')->assertSet('aprobando', true)
        ->assertSet('autorizoSinStock', false)->assertSee('Hay 1 → quedará en −4');
    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Emitida);

    // La lista autorizada la fija el servidor.
    expect(fn () => $pantalla->set('materialesSinStock', []))->toThrow(Exception::class);

    $pantalla->set('autorizoSinStock', true)->call('aprobar')->assertHasNoErrors()->assertSet('aprobando', false);
    expect(stockDe($this->matriz, $this->soda))->toBe('-6.000')->and(pssLotes($this->fragancia, $this->matriz))->toBe(['sin lote' => '-4.000']);

    Livewire::withQueryParams(['producto' => (string) $this->limpiador->id])->test(OrdenFormulario::class)
        ->set('sucursal_id', (string) $this->matriz->id)->set('cantidad', '10')->assertSee('al aprobarla podrás autorizar');
});

test('with the switch off the window keeps the usual notice and never offers the authorization', function () {
    Livewire::test(OrdenDetalle::class, ['orden' => pssOrden($this->admin, $this->limpiador, $this->matriz)])
        ->assertSee('no se podrá aprobar hasta que haya stock')
        ->set('aprobando', true)->assertSee('Disponible 4 · faltan 6')->assertDontSee('autorizo el stock negativo')
        ->set('autorizoSinStock', true)->call('aprobar')->assertHasErrors('lineas');

    expect(stockDe($this->matriz, $this->soda))->toBe('4.000');
});

test('packaging: containers can go negative with authorization, the bulk never', function () {
    pssPermitir($this->empresa);
    [$botella, $presentacion, $granelLote] = pssEnvasado($this);
    $datos = fn (array $extra = []): array => $extra + [
        'sucursal_id' => $this->matriz->id, 'granel_id' => $this->limpiador->id, 'lote_id' => $granelLote, 'unidades' => [$presentacion->id => '8'],
        'granel_real' => '8', 'envases' => [$botella->id => '8'], 'nota' => null, 'clave' => (string) Str::uuid(),
    ];
    $envasar = fn (array $extra): string => implode(' ', pssErrores(fn () => app(RegistrarEnvasado::class)->ejecutar($this->admin, $datos($extra)))['lineas'] ?? []);

    expect($envasar([]))->toContain('Botella: stock disponible 5')
        // El granel no se puede autorizar aunque la petición lo nombre.
        ->and($envasar(['granel_real' => '25', 'sin_stock' => [$botella->id, $this->limpiador->id]]))->toContain('Limpiador')->not->toContain('Botella')
        ->and(Envasado::query()->count())->toBe(0);

    $clave = (string) Str::uuid();
    $envasado = app(RegistrarEnvasado::class)->ejecutar($this->admin, $datos(['sin_stock' => [$botella->id], 'clave' => $clave]));
    app(RegistrarEnvasado::class)->ejecutar($this->admin, $datos(['sin_stock' => [$botella->id], 'clave' => $clave]));

    expect(stockDe($this->matriz, $botella))->toBe('-3.000')->and(stockDe($this->matriz, $presentacion))->toBe('8.000')
        ->and(stockDe($this->matriz, $this->limpiador))->toBe('12.000')
        ->and(Auditoria::query()->where('accion', 'envasado.registrado')->where('entidad_id', $envasado->id)->sole()->despues['sin_stock'])->toEqual([$botella->id => '-3.000']);
    pssCuadra();

    Livewire::withQueryParams(['granel' => (string) $this->limpiador->id])->test(EnvasadoFormulario::class)
        ->set('sucursal_id', (string) $this->matriz->id)->set('unidades.'.$presentacion->id, '2')
        ->assertSee('Hay −3 → quedará en −5')->assertSeeHtml('disabled data-test="registrar-envasado"')->assertDontSee('Falta el costo')
        ->call('guardar')->assertHasErrors('lineas')
        ->set('autorizoSinStock', true)->call('guardar')->assertHasNoErrors();
    expect(stockDe($this->matriz, $botella))->toBe('-5.000');
});

/**
 * Botella (5 en stock a Bs 1), presentación de 1 L del limpiador y 20 L de granel en el lote G-1 a Bs 3.
 *
 * @return array{Producto, Producto, int}
 */
function pssEnvasado(object $t, string $costoBotella = '1', string $costoGranel = '3'): array
{
    $botella = pssMateria($t->admin, $t->und, 'Botella', false, ['costo_inicial' => $costoBotella]);
    $presentacion = Producto::factory()->enUnidad($t->litro)->create(['nombre' => 'Limpiador botella', 'contenido' => '1', 'controla_vencimiento' => true]);
    $ficha = $presentacion->fresh();
    app(GuardarProducto::class)->actualizar($t->admin, $ficha, [
        'nombre' => $ficha->nombre, 'contenido' => $ficha->contenido, 'tipo_venta' => $ficha->tipo_venta, 'unidad_medida_id' => $ficha->unidad_medida_id,
        'precio_consumidor' => $ficha->precio_consumidor, 'stock_minimo' => '0', 'clase' => $ficha->clase, 'controla_stock' => true, 'controla_vencimiento' => true,
        'presentacion' => ['granel_id' => (string) $t->limpiador->id, 'granel_por_unidad' => '1', 'envases' => [['producto_id' => $botella->id, 'cantidad' => '1']]],
    ]);
    app(RegistrarAjuste::class)->ejecutar($t->admin, [
        'tipo' => 'entrada', 'motivo' => 'reposicion_manual', 'sucursal_id' => $t->matriz->id, 'nota' => 'Inventario inicial', 'clave' => (string) Str::uuid(),
        'lineas' => [['producto_id' => $botella->id, 'cantidad' => '5'], ['producto_id' => $t->limpiador->id, 'cantidad' => '20', 'lote' => 'G-1', 'vencimiento' => '31/12/2029']],
    ]);
    $t->limpiador->forceFill(['costo_promedio' => $costoGranel])->save();

    return [$botella, $presentacion, (int) Lote::query()->where('numero', 'G-1')->value('id')];
}

test('a material without cost blocks the approval until its cost is written, once, in the same window', function () {
    $colorante = pssMateria($this->admin, $this->kg, 'Colorante');
    $agua = pssMateria($this->admin, $this->litro, 'Agua');
    cargarStock($this->admin, $this->matriz, $colorante, '50');
    cargarStock($this->admin, $this->matriz, $agua, '50');
    app(GuardarReceta::class)->ejecutar($this->admin, [
        'producto_id' => $this->limpiador->id, 'cantidad_base' => '10', 'nota' => null, 'version' => 1,
        'lineas' => [['producto_id' => $colorante->id, 'cantidad' => '2'], ['producto_id' => $agua->id, 'cantidad' => '8']],
    ]);
    $orden = pssOrden($this->admin, $this->limpiador, $this->matriz);
    $errores = fn (array $datos): array => array_keys(pssErrores(fn () => app(AprobarOrden::class)->ejecutar($this->admin, $orden, $datos)));

    expect($errores([]))->toBe(["costos.{$colorante->id}", "costos.{$agua->id}"])
        ->and($errores(['costos' => [$colorante->id => '0', $agua->id => '-1']]))->toHaveCount(2)
        ->and($errores(['costos' => [$colorante->id => ['x'], $agua->id => 'abc'], 'gratis' => 'x']))->toHaveCount(2)
        ->and($errores(['costos' => [$colorante->id => '35.5'], 'gratis' => []]))->toBe(["costos.{$agua->id}"])
        // Nada se guardó: ni el costo que sí era válido.
        ->and((string) $colorante->fresh()->costo_promedio)->toBe('0.000000')
        ->and(stockDe($this->matriz, $colorante))->toBe('50.000');

    Livewire::test(OrdenDetalle::class, ['orden' => $orden])
        ->assertSee('Hay materias primas sin costo')->assertSeeHtml('data-test="sin-costo-'.$colorante->id.'"')
        ->set('aprobando', true)
        ->assertSee('Sin costo · Costo por kg (Bs)')->assertSee('Completa el costo de cada materia prima para aprobar.')
        ->assertSeeHtml('disabled data-test="confirmar-aprobar"')
        ->call('aprobar')->assertHasErrors(["costos.{$colorante->id}", "costos.{$agua->id}"])
        ->set('costos.'.$colorante->id, '35,5')
        ->set('gratis.'.$agua->id, true)
        ->assertDontSeeHtml('disabled data-test="confirmar-aprobar"')
        ->call('aprobar')->assertHasNoErrors()->assertSet('aprobando', false);

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Aprobada)
        ->and($colorante->fresh())->costo_promedio->toBe('35.500000')->sin_costo->toBeFalse()
        ->and($agua->fresh())->costo_promedio->toBe('0.000000')->sin_costo->toBeTrue()
        ->and($orden->items()->get()->pluck('costo_unitario', 'producto_id')->map(fn ($c) => (string) $c)->all())->toBe([$colorante->id => '35.500000', $agua->id => '0.000000'])
        ->and(Auditoria::query()->where('accion', 'producto.costo_registrado')->sole())->entidad_id->toBe($colorante->id)->usuario_id->toBe($this->admin->id)
        ->and(Auditoria::query()->where('accion', 'producto.sin_costo')->sole()->entidad_id)->toBe($agua->id);

    // La siguiente orden ya no pregunta nada, y un costo enviado de más se ignora.
    $siguiente = pssOrden($this->admin, $this->limpiador, $this->matriz);
    Livewire::test(OrdenDetalle::class, ['orden' => $siguiente])->assertDontSee('Hay materias primas sin costo')
        ->set('aprobando', true)->assertDontSee('Sin costo')->assertSee('Gratis');
    app(AprobarOrden::class)->ejecutar($this->admin, $siguiente, ['costos' => [$colorante->id => '1'], 'gratis' => [$colorante->id]]);
    expect($colorante->fresh())->costo_promedio->toBe('35.500000')->sin_costo->toBeFalse();
});

test('the window proposes the last cost paid in a purchase, only of the same company', function () {
    DB::table('productos')->where('id', $this->soda->id)->update(['costo_promedio' => '0']);
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->fragancia->id, 'cantidad' => '20', 'costo' => '80', 'lote' => 'F-1', 'vencimiento' => '31/12/2028']]);
    cargarStock($this->admin, $this->matriz, $this->soda, '20');

    Livewire::test(OrdenDetalle::class, ['orden' => $orden = pssOrden($this->admin, $this->limpiador, $this->matriz)])
        ->assertSet('costos', [])
        ->set('aprobando', true)->assertSet('costos.'.$this->soda->id, '12')->assertSee('Es el último costo de compra')
        ->set('aprobando', false)->assertSet('costos', [])
        ->set('aprobando', true)->call('aprobar')->assertHasNoErrors();
    expect($this->soda->fresh()->costo_promedio)->toBe('12.000000')->and($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Aprobada);

    [$otra] = empresaConAdministrador();
    DB::table('productos')->where('id', $this->soda->id)->update(['costo_promedio' => '0']);
    expect(CostosPendientes::de($otra->id, [$this->soda->id]))->toBe([])
        ->and(CostosPendientes::de($this->empresa->id, [$this->soda->id, $this->fragancia->id]))->toBe([$this->soda->id => '12']);
});

test('packaging asks for the cost of the bulk and the containers and keeps it in their records', function () {
    [$botella, $presentacion] = pssEnvasado($this, '', '0');

    Livewire::withQueryParams(['granel' => (string) $this->limpiador->id])->test(EnvasadoFormulario::class)
        ->set('sucursal_id', (string) $this->matriz->id)
        ->assertDontSee('Falta el costo')
        ->set('unidades.'.$presentacion->id, '4')
        ->assertSee('Falta el costo')->assertSee('Sin costo · Costo por L (Bs)')->assertSee('Sin costo · Costo por und. (Bs)')
        ->assertSeeHtml('disabled data-test="registrar-envasado"')
        ->call('guardar')->assertHasErrors(["costos.{$this->limpiador->id}", "costos.{$botella->id}"])
        ->set('costos.'.$this->limpiador->id, '3')->set('costos.'.$botella->id, '1.5')
        ->call('guardar')->assertHasNoErrors();

    // 4 L × 3 + 4 botellas × 1,50 = 18; 4,50 por unidad.
    expect((string) Envasado::query()->sole()->costo_total)->toBe('18.000000')
        ->and($presentacion->fresh()->costo_promedio)->toBe('4.500000')
        ->and($this->limpiador->fresh()->costo_promedio)->toBe('3.000000')
        ->and($botella->fresh()->costo_promedio)->toBe('1.500000');
});

test('a purchase at Bs 0 without previous stock keeps the known cost; with stock it still lowers the average', function () {
    expect(CostoPromedio::promedio('0', '12', '5', '0'))->toBe('12')
        ->and(CostoPromedio::promedio('-6', '12', '5', '0'))->toBe('12')
        ->and(CostoPromedio::promedio('5', '12', '5', '0'))->toBe('6.000000')
        ->and(CostoPromedio::promedio('-6', '12', '5', '50'))->toBe('10.000000');

    pssPermitir($this->empresa);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    pssComprar($this->admin, $this->matriz, [
        ['producto_id' => $this->soda->id, 'cantidad' => '10', 'costo' => '0'],
        ['producto_id' => $this->fragancia->id, 'cantidad' => '10', 'costo' => '100', 'lote' => 'F-9', 'vencimiento' => '31/12/2029'],
    ]);
    expect($this->soda->fresh()->costo_promedio)->toBe('12.000000')->and($this->fragancia->fresh()->costo_promedio)->toBe('100.000000');
});

test('the raw material form lets the cost be written while it is 0, even with purchases, or marks it as free', function () {
    $regalo = pssMateria($this->admin, $this->kg, 'Muestra');
    pssComprar($this->admin, $this->matriz, [['producto_id' => $regalo->id, 'cantidad' => '5', 'costo' => '0'], ['producto_id' => $this->soda->id, 'cantidad' => '1', 'costo' => '12']]);
    expect($regalo->fresh()->costo_promedio)->toBe('0.000000');

    Livewire::test(MateriaPrimaFormulario::class, ['producto' => $regalo->fresh()])
        ->assertSee('No tiene costo (es gratis)')->assertDontSeeHtml('disabled placeholder="0,00" data-test="materia-costo-inicial"')
        ->set('sin_costo', true)->call('guardar')->assertHasNoErrors();
    expect($regalo->fresh())->sin_costo->toBeTrue()->costo_promedio->toBe('0.000000');

    Livewire::test(MateriaPrimaFormulario::class, ['producto' => $regalo->fresh()])
        ->assertSet('sin_costo', true)->set('sin_costo', false)->set('costo_inicial', '7,25')->call('guardar')->assertHasNoErrors();
    expect($regalo->fresh())->sin_costo->toBeFalse()->costo_promedio->toBe('7.250000');

    // Con costo y compras vuelve a calcularlo el sistema.
    Livewire::test(MateriaPrimaFormulario::class, ['producto' => $regalo->fresh()])
        ->assertDontSee('No tiene costo (es gratis)')->assertSeeHtml('disabled placeholder="0,00" data-test="materia-costo-inicial"');

    // Una compra que entra con la ficha abierta gana: no se pisa su costo.
    DB::table('productos')->where('id', $regalo->id)->update(['costo_promedio' => '0']);
    $vieja = $regalo->fresh();
    DB::table('productos')->where('id', $regalo->id)->update(['costo_promedio' => '9']);
    app(GuardarMateriaPrima::class)->actualizar($this->admin, $vieja, ['nombre' => 'Muestra', 'unidad_medida_id' => $this->kg->id, 'costo_inicial' => '5']);
    expect($regalo->fresh()->costo_promedio)->toBe('9.000000');
});

test('Materias primas filters the negative ones and corrects them by count; Inicio warns whoever manages production', function () {
    pssPermitir($this->empresa);
    $this->get(route('dashboard'))->assertDontSee('data-test="aviso-materias-negativas"', false);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    guiaTerminada($this->empresa);

    expect(StockNegativo::porSucursal($this->empresa->id))->toBe([])
        ->and(StockNegativo::porSucursal($this->empresa->id, null, Producto::CLASE_MATERIA_PRIMA))->toBe([['sucursal_id' => $this->matriz->id, 'sucursal' => 'Casa Matriz', 'productos' => 2]]);
    $this->get(route('dashboard'))->assertSee('2 materias primas con stock negativo');

    $pantalla = Livewire::withQueryParams(['filtro' => 'negativo', 'sucursal' => (string) $this->matriz->id])->test(MateriasPrimas::class)
        ->assertSee('Soda')->assertSee('Fragancia')->assertSee('Stock negativo')->assertSee('Corregir')
        ->call('corregirStock', $this->soda->id, $this->matriz->id)
        ->set('contado', '2')->assertDontSee('N.º de lote')->assertSee('Se registrará un ajuste de +8')
        ->call('guardarCorreccion')->assertHasNoErrors()->assertDontSee('Soda');
    expect(stockDe($this->matriz, $this->soda))->toBe('2.000');

    // Con lote: lo contado entra al lote que se indica y «Sin lote» queda en cero.
    $pantalla->call('corregirStock', $this->fragancia->id, $this->matriz->id)
        ->set('contado', '5')->assertSee('N.º de lote')
        ->call('guardarCorreccion')->assertHasErrors('lineas')
        ->set('loteConteo', 'F-7')->set('vencimientoConteo', '12/2029')
        ->call('guardarCorreccion')->assertHasNoErrors();
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-7' => '5.000'])->and(stockDe($this->matriz, $this->fragancia))->toBe('5.000');
    pssCuadra();

    [, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    expect(fn () => app(CorregirStockNegativo::class)->ejecutar($adminB, [
        'sucursal_id' => $this->matriz->id, 'producto_id' => $this->fragancia->id, 'saldo_visto' => '-2', 'contado' => '1', 'nota' => 'x', 'clave' => (string) Str::uuid(),
    ]))->toThrow(ValidationException::class);
});

test('counting zero, or with expired units on the shelf, also settles a material with lots', function () {
    pssPermitir($this->empresa);
    $aprobar = fn () => app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    $corregir = fn (string $visto, string $contado, array $lote = []) => app(CorregirStockNegativo::class)->ejecutar($this->admin, $lote + [
        'sucursal_id' => $this->matriz->id, 'producto_id' => $this->fragancia->id, 'saldo_visto' => $visto, 'contado' => $contado, 'nota' => 'Conteo', 'clave' => (string) Str::uuid(),
    ]);
    $aprobar();
    $corregir('-2', '0');
    expect(pssLotes($this->fragancia, $this->matriz))->toBe([]);

    // Quedan 3 vencidas en el estante y se usaron 5 sin registrar: total −2.
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->fragancia->id, 'cantidad' => '3', 'costo' => '80', 'lote' => 'F-8', 'vencimiento' => '31/12/2029']]);
    DB::table('lotes')->where('numero', 'F-8')->update(['vencimiento' => '2026-01-31']);
    $aprobar();
    expect(fn () => $corregir('-2', '1'))->toThrow(ValidationException::class, 'lotes vencidos');
    $corregir('-2', '4', ['lote' => 'F-10', 'vencimiento' => '31/12/2029']);
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-8' => '3.000', 'F-10' => '1.000'])->and(stockDe($this->matriz, $this->fragancia))->toBe('4.000');
    pssCuadra();
});

test('a material short of lot is also listed and corrected when expired units keep its total positive', function () {
    pssPermitir($this->empresa);
    pssComprar($this->admin, $this->matriz, [['producto_id' => $this->fragancia->id, 'cantidad' => '5', 'costo' => '80', 'lote' => 'F-2', 'vencimiento' => '31/12/2029']]);
    DB::table('lotes')->whereIn('numero', ['F-1', 'F-2'])->update(['vencimiento' => '2026-01-31']);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    expect(stockDe($this->matriz, $this->fragancia))->toBe('3.000')
        ->and(StockNegativo::porSucursal($this->empresa->id, null, Producto::CLASE_MATERIA_PRIMA)[0]['productos'])->toBe(2);

    Livewire::withQueryParams(['filtro' => 'negativo', 'sucursal' => (string) $this->matriz->id])->test(MateriasPrimas::class)
        ->assertSee('Fragancia')->assertSee('Sin lote: −5')
        ->call('corregirStock', $this->fragancia->id, $this->matriz->id)->assertSee('Hay 8 en lotes vencidos y faltan 5 «Sin lote».')
        ->set('contado', '8')->assertDontSee('N.º de lote')->call('guardarCorreccion')->assertHasNoErrors()->assertDontSee('Fragancia');
    expect(pssLotes($this->fragancia, $this->matriz))->toBe(['F-1' => '3.000', 'F-2' => '5.000']);
    pssCuadra();
});

test('unmarking the lot control of a negative material leaves its lots at zero and its total as it was', function () {
    pssPermitir($this->empresa);
    app(AprobarOrden::class)->ejecutar($this->admin, pssOrden($this->admin, $this->limpiador, $this->matriz), ['sin_stock' => [$this->soda->id, $this->fragancia->id]]);
    app(GuardarMateriaPrima::class)->actualizar($this->admin, $this->fragancia->fresh(), ['nombre' => 'Fragancia', 'unidad_medida_id' => $this->kg->id, 'controla_vencimiento' => false]);

    expect(pssLotes($this->fragancia, $this->matriz))->toBe([])->and(stockDe($this->matriz, $this->fragancia))->toBe('-2.000')
        // Volver a marcarlo exige regularizar antes.
        ->and(fn () => app(GuardarMateriaPrima::class)->actualizar($this->admin, $this->fragancia->fresh(), ['nombre' => 'Fragancia', 'unidad_medida_id' => $this->kg->id, 'controla_vencimiento' => true]))
        ->toThrow(ValidationException::class, 'stock negativo');
});

test('whoever has the Producción permission can authorize, in their own branch and company', function () {
    pssPermitir($this->empresa);
    $gestor = darExtras(User::factory()->vendedor($this->matriz)->create(), Permiso::ProduccionGestionar);
    $datos = ['sin_stock' => [$this->soda->id, $this->fragancia->id]];
    $orden = pssOrden($this->admin, $this->limpiador, $this->matriz);
    $enNorte = pssOrden($this->admin, $this->limpiador, $this->norte);

    $vendedor = User::factory()->vendedor($this->matriz)->create();
    $this->actingAs($vendedor);
    expect(fn () => app(AprobarOrden::class)->ejecutar($vendedor, $orden, $datos))->toThrow(AuthorizationException::class);

    $this->actingAs($gestor);
    app(AprobarOrden::class)->ejecutar($gestor, $orden, $datos);
    expect(stockDe($this->matriz, $this->soda))->toBe('-6.000')
        ->and(Auditoria::query()->where('accion', 'orden_produccion.aprobada')->sole()->usuario_id)->toBe($gestor->id);
    // La orden de otra sucursal no se aprueba: antes descontaba de la sucursal del usuario.
    expect(fn () => app(AprobarOrden::class)->ejecutar($gestor, $enNorte, $datos))->toThrow(AuthorizationException::class);
    expect($enNorte->fresh()->estado)->toBe(EstadoOrdenProduccion::Emitida)
        ->and(stockDe($this->norte, $this->soda))->toBe('0.000')->and(stockDe($this->matriz, $this->soda))->toBe('-6.000');

    // En los formularios solo elige la suya, aunque la petición mande otra.
    Livewire::withQueryParams(['producto' => (string) $this->limpiador->id])->test(OrdenFormulario::class)
        ->assertSeeHtml('value="'.$this->matriz->id.'"')->assertDontSee('Norte');
    Livewire::test(EnvasadoFormulario::class)->assertDontSee('Norte');
});
