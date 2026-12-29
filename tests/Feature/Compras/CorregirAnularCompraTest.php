<?php

use App\Domain\AgenteMozi\ContextoAgente;
use App\Domain\AgenteMozi\Datos\CatalogoDatos;
use App\Domain\AgenteMozi\Datos\ConsultaDatos;
use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Compras\Actions\AnularCompra;
use App\Domain\Compras\Actions\CorregirCompra;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Compras\Consultas\ListadoCompras;
use App\Domain\Contactos\Consultas\ListadoProveedores;
use App\Domain\CuentasPagar\Actions\AnularPagoCuenta;
use App\Domain\CuentasPagar\Actions\RegistrarPagoCuenta;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Inventario\LibroStock;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Produccion\CostosPendientes;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Periodo;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Enums\TipoOperacionInventario;
use App\Livewire\Compras\Detalle;
use App\Livewire\Compras\Lista;
use App\Livewire\Compras\NuevaCompra;
use App\Livewire\Contactos\ProveedorFicha;
use App\Livewire\Cuentas\Anular;
use App\Livewire\Inventario\TrazabilidadLote;
use App\Livewire\Reportes\Panel;
use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\CuentaPagar;
use App\Models\Lote;
use App\Models\MovimientoCaja;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Corregir y anular compras (decisión del propietario, 29/12/2026): nada se borra ni se edita; anular saca el stock,
 * devuelve el dinero y anula la deuda, y corregir hace eso y registra la compra corregida en una sola operación.
 */

/** @param array<string, mixed> $extra */
function cacDatos(object $t, array $lineas, array $extra = []): array
{
    return $extra + [
        'sucursal_id' => $t->sucursal->id, 'proveedor_id' => $t->proveedor->id, 'referencia' => null, 'lineas' => $lineas,
        'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ];
}

function cacComprar(object $t, array $lineas, array $extra = []): Compra
{
    return app(RegistrarCompra::class)->ejecutar($t->admin, cacDatos($t, $lineas, $extra));
}

function cacAnular(object $t, Compra $compra, array $extra = []): Compra
{
    return app(AnularCompra::class)->ejecutar($t->admin, $compra, $extra + ['motivo' => 'Se registró dos veces', 'externo' => true]);
}

function cacCorregir(object $t, Compra $compra, array $lineas, array $extra = []): Compra
{
    return app(CorregirCompra::class)->ejecutar($t->admin, $compra, cacDatos($t, $lineas, $extra + ['motivo' => 'Precio equivocado']));
}

/** @return array{producto_id: int, cantidad: string, costo: string, lote?: string, vencimiento?: string} */
function cacLinea(Producto $producto, string $cantidad, string $costo, ?string $lote = null): array
{
    return ['producto_id' => $producto->id, 'cantidad' => $cantidad, 'costo' => $costo] + ($lote === null ? [] : ['lote' => $lote, 'vencimiento' => '31/12/2028']);
}

function cacSalida(object $t, Producto $producto, string $cantidad, string $tipo = 'salida'): OperacionInventario
{
    return app(RegistrarAjuste::class)->ejecutar($t->admin, [
        'tipo' => $tipo, 'motivo' => $tipo === 'salida' ? 'merma' : 'reposicion_manual', 'sucursal_id' => $t->sucursal->id,
        'nota' => 'Prueba', 'lineas' => [$producto->id => $cantidad], 'clave' => (string) Str::uuid(),
    ]);
}

function cacCosto(Producto $producto): string
{
    return (string) DB::table('productos')->where('id', $producto->id)->value('costo_promedio');
}

function cacMateria(object $t, string $nombre, bool $lote = false): Producto
{
    return app(GuardarMateriaPrima::class)->crear($t->admin, [
        'nombre' => $nombre, 'unidad_medida_id' => $t->ml->id, 'usos' => '', 'stock_minimo' => '', 'stock_maximo' => '', 'controla_vencimiento' => $lote,
    ]);
}

/** Dinero neto (ingresos − egresos) de la empresa, en céntimos exactos. */
function cacNeto(object $t): string
{
    return (string) DB::table('movimientos_caja')->where('empresa_id', $t->empresa->id)
        ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'ingreso' THEN monto ELSE -monto END), 0) AS neto")->value('neto');
}

/** @return array<string, string> saldo de cada lote de la sucursal, solo los distintos de cero */
function cacLotes(object $t, Producto $producto): array
{
    return DB::table('stock_lotes as sl')->join('lotes as l', 'l.id', '=', 'sl.lote_id')
        ->where('sl.producto_id', $producto->id)->where('sl.sucursal_id', $t->sucursal->id)->where('sl.cantidad', '<>', 0)->orderBy('l.id')
        ->get(['l.numero', 'sl.cantidad'])->mapWithKeys(fn ($f): array => [$f->numero ?? 'sin lote' => (string) $f->cantidad])->all();
}

/** El último movimiento de cada saldo coincide con el saldo, y los lotes suman el total. */
function cacCuadra(): void
{
    foreach (DB::table('stock_niveles')->get() as $nivel) {
        $suma = DB::table('movimientos_stock')->where('sucursal_id', $nivel->sucursal_id)->where('producto_id', $nivel->producto_id)->sum('cantidad');
        expect(bccomp((string) $suma, (string) $nivel->cantidad, 3))->toBe(0);
    }

    foreach (DB::table('stock_lotes')->groupBy('sucursal_id', 'producto_id')->selectRaw('sucursal_id, producto_id, SUM(cantidad) AS suma')->get() as $fila) {
        expect((string) DB::table('stock_niveles')->where('sucursal_id', $fila->sucursal_id)->where('producto_id', $fila->producto_id)->value('cantidad'))->toBe((string) $fila->suma);
    }
}

/** @return list<string> */
function cacErrores(callable $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return array_merge(...array_values($e->errors()));
    }

    return [];
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', 'America/La_Paz'));
    [$this->empresa, $this->admin] = empresaConAdministrador();
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::Produccion]);
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->ml = new UnidadMedida(['nombre' => 'Mililitro', 'abreviatura' => 'ml', 'admite_decimales' => true, 'unidad_medida_sin' => 57]);
    $this->ml->empresa_id = $this->empresa->id;
    $this->ml->save();

    foreach (['proveedor' => 'Químicos del Oriente', 'otroProveedor' => 'Droguería Sur'] as $campo => $nombre) {
        $proveedor = new Proveedor(['nombre' => $nombre]);
        $proveedor->empresa_id = $this->empresa->id;
        $proveedor->save();
        $this->{$campo} = $proveedor;
    }

    $this->alcohol = cacMateria($this, 'Alcohol');
    $this->arroz = productoDe($this->empresa, ['nombre' => 'Arroz 5kg']);
    $this->actingAs($this->admin);
});

/* ---------- Anular ---------- */

test('annulling a cash purchase takes the stock out, returns the money today and leaves the original day as it was', function () {
    $compra = cacComprar($this, [cacLinea($this->alcohol, '25000', '0.0018'), cacLinea($this->arroz, '10', '28.50')], ['metodo' => 'mixto', 'efectivo' => '300', 'electronico' => '30']);
    expect($compra->total)->toBe('330.00');

    $this->travelTo(CarbonImmutable::parse('2026-12-29 09:00', 'America/La_Paz'));
    $anulada = cacAnular($this, $compra);
    // Doble clic o reintento: no hace nada más.
    cacAnular($this, $compra->refresh());

    $operacion = OperacionInventario::query()->latest('id')->firstOrFail();
    expect($anulada->estaAnulado())->toBeTrue()
        ->and($anulada->motivo_anulacion)->toBe('Se registró dos veces')
        ->and($anulada->anulado_por)->toBe($this->admin->id)
        ->and($anulada->operacion_anulacion_id)->toBe($operacion->id)
        ->and($operacion->codigo())->toBe('ANC-00001')
        ->and(OperacionInventario::query()->count())->toBe(2)
        ->and(stockDe($this->sucursal, $this->alcohol))->toBe('0.000')
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('0.000')
        ->and(MovimientoCaja::query()->where('origen_tipo', 'anulacion_compra')->orderBy('metodo')->get()->map->only(['sentido', 'metodo', 'monto', 'origen_id'])->all())
        ->toEqualCanonicalizing([
            ['sentido' => 'ingreso', 'metodo' => 'efectivo', 'monto' => '300.00', 'origen_id' => $compra->id],
            ['sentido' => 'ingreso', 'metodo' => 'electronico', 'monto' => '30.00', 'origen_id' => $compra->id],
        ])
        ->and(cacNeto($this))->toBe('0.00')
        ->and(Cobros::resumen($this->empresa->id, Periodo::dia('2026-12-28'))['neto'])->toBe('-330.00')
        ->and(Cobros::resumen($this->empresa->id, Periodo::dia('2026-12-29'))['neto'])->toBe('330.00')
        ->and(Auditoria::query()->where('accion', 'compra.anulada')->count())->toBe(1);

    // Vuelve a caja, pero no es un cobro: no suma en «Cobrado hoy», «Cobros reales» ni en su lista.
    $hoy = Periodo::dia('2026-12-29');
    expect(Cobros::resumen($this->empresa->id, $hoy)['cobrado'])->toBe(['efectivo' => '0.00', 'electronico' => '0.00', 'total' => '0.00'])
        ->and(Cobros::porDia($this->empresa->id, $hoy))->toBe([])
        ->and((string) Cobros::porSucursal($this->empresa->id, $hoy)[0]->cobrado)->toBe('0.00')
        ->and(Cobros::detalle($this->empresa->id, $hoy, soloCobros: true)->count())->toBe(0);
    Livewire::test(Panel::class)->set('pestana', 'cobros')->assertViewHas('cobros', fn (array $cobros): bool => $cobros['total'] === '0.00')->assertDontSee('Devolución de compra anulada');
    guiaTerminada($this->empresa);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Bs 330,00');

    $fila = Cobros::detalle($this->empresa->id, Periodo::dia('2026-12-29'))->sole();
    expect(Cobros::concepto($fila))->toBe('Devolución de compra anulada')
        ->and(Cobros::referencia($fila))->toBe('COM-00001')
        ->and((string) $fila->total)->toBe('330.00');
    cacCuadra();
});

test('annulling a credit purchase annuls its debt and moves no money; a partial one returns only what was paid', function () {
    $credito = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['condicion' => 'credito', 'vencimiento' => '2027-01-28']);
    $parcial = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['condicion' => 'parcial', 'pagado' => '50.35', 'vencimiento' => '2027-01-28']);

    cacAnular($this, $credito);
    expect(DB::table('movimientos_caja')->where('origen_tipo', 'anulacion_compra')->count())->toBe(0);
    cacAnular($this, $parcial);

    expect(CuentaPagar::query()->whereNull('anulado_at')->count())->toBe(0)
        ->and(CuentaPagar::query()->pluck('motivo_anulacion')->unique()->all())->toBe(['Se registró dos veces'])
        ->and(MovimientoCaja::query()->where('origen_tipo', 'anulacion_compra')->sole()->monto)->toBe('50.35')
        ->and(cacNeto($this))->toBe('0.00')
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('0.000');
});

test('a debt with payments has to be cleared first, then the purchase can be annulled', function () {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['condicion' => 'credito', 'vencimiento' => '2027-01-28']);
    $pago = app(RegistrarPagoCuenta::class)->ejecutar($this->admin, $compra->cuentaPagar, [
        'sucursal_id' => $this->sucursal->id, 'metodo' => 'electronico', 'monto' => '80', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    $aviso = 'Su deuda CXP-00001 ya tiene pagos. Anúlalos primero en Cuentas por pagar y vuelve a intentarlo.';

    expect(cacErrores(fn () => cacAnular($this, $compra)))->toBe([$aviso])
        ->and(cacErrores(fn () => cacCorregir($this, $compra, [cacLinea($this->arroz, '10', '18')])))->toBe([$aviso])
        ->and(Compra::query()->count())->toBe(1)
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('10.000');
    Livewire::test(Detalle::class, ['compra' => $compra])->assertSee($aviso)->assertDontSee('data-test="corregir-compra"', false);

    app(AnularPagoCuenta::class)->ejecutar($this->admin, $pago, ['motivo' => 'Compra equivocada', 'externo' => true]);
    expect(cacAnular($this, $compra->refresh())->estaAnulado())->toBeTrue()->and(cacNeto($this))->toBe('0.00');
});

test('a purchase whose stock was already used cannot be annulled and nothing changes', function () {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    cacSalida($this, $this->arroz, '4');
    $errores = cacErrores(fn () => cacAnular($this, $compra));

    expect($errores[0])->toBe('No se puede anular: ya se usó, vendió o traspasó parte de lo que ingresó COM-00001. Si solo está mal el precio o el proveedor, usa Corregir.')
        ->and($errores[1])->toContain('Arroz 5kg')
        ->and($compra->refresh()->estaAnulado())->toBeFalse()
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('6.000')
        ->and(cacNeto($this))->toBe('-200.00')
        ->and(MovimientoCaja::query()->count())->toBe(1);
});

test('cash paid from a till returns to an open shift; without one the user has to choose', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '500');
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['externo' => false, 'turno_id' => $turno->id]);
    expect($compra->turno_caja_id)->toBe($turno->id);

    cacAnular($this, $compra, ['externo' => false, 'turno_id' => $turno->id]);
    expect(MovimientoCaja::query()->where('origen_tipo', 'anulacion_compra')->sole()->only(['turno_caja_id', 'monto']))->toBe(['turno_caja_id' => $turno->id, 'monto' => '200.00']);

    $sinCaja = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $otra = cacComprar($this, [cacLinea($this->arroz, '1', '20')], ['sucursal_id' => $sinCaja->id]);
    expect(cacErrores(fn () => cacAnular($this, $otra, ['externo' => false])))->not->toBe([])
        ->and($otra->refresh()->estaAnulado())->toBeFalse();
});

/* ---------- Corregir ---------- */

test('correcting price and supplier replaces the purchase in one step, even if part of it was already used', function () {
    $compra = cacComprar($this, [cacLinea($this->alcohol, '25000', '0.0018')]);
    cacSalida($this, $this->alcohol, '20000');

    $this->travelTo(CarbonImmutable::parse('2026-12-29 09:00', 'America/La_Paz'));
    $clave = (string) Str::uuid();
    $corregida = cacCorregir($this, $compra, [cacLinea($this->alcohol, '25000', '0.0016')], ['proveedor_id' => $this->otroProveedor->id, 'clave' => $clave]);
    // Doble clic: la misma confirmación devuelve la misma compra.
    $repetida = cacCorregir($this, $compra->refresh(), [cacLinea($this->alcohol, '25000', '0.0016')], ['proveedor_id' => $this->otroProveedor->id, 'clave' => $clave]);

    expect($repetida->id)->toBe($corregida->id)
        ->and(Compra::query()->count())->toBe(2)
        ->and($corregida)->total->toBe('40.00')->proveedor_id->toBe($this->otroProveedor->id)->corrige_compra_id->toBe($compra->id)
        ->and($corregida->codigo())->toBe('COM-00002')
        ->and($compra->refresh()->estaAnulado())->toBeTrue()
        ->and($compra->reemplazo?->id)->toBe($corregida->id)
        ->and(stockDe($this->sucursal, $this->alcohol))->toBe('5000.000')
        ->and(cacNeto($this))->toBe('-40.00')
        ->and(cacCosto($this->alcohol))->toBe('0.001600')
        ->and(Cobros::resumen($this->empresa->id, Periodo::dia('2026-12-28'))['neto'])->toBe('-45.00')
        ->and(Cobros::resumen($this->empresa->id, Periodo::dia('2026-12-29'))['neto'])->toBe('5.00');

    // Otra confirmación distinta sobre la que ya se corrigió no registra una tercera.
    expect(cacErrores(fn () => cacCorregir($this, $compra, [cacLinea($this->alcohol, '25000', '0.0015')])))
        ->toBe(['La compra COM-00001 ya se corrigió: la reemplaza COM-00002.'])
        ->and(Compra::query()->count())->toBe(2);
    cacCuadra();
});

test('a price can be corrected while the stock is below zero, but the quantity cannot go below what was used', function () {
    $this->empresa->forceFill(['vender_sin_stock' => true])->save();
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    cacSalida($this, $this->arroz, '7');
    $menos = cacErrores(fn () => cacCorregir($this, $compra, [cacLinea($this->arroz, '5', '18')]));

    expect($menos[0])->toBe('No se puede corregir así: ya se usó, vendió o traspasó parte de lo que ingresó COM-00001. Deja la cantidad y el lote que tenía, o al menos lo que ya se usó.')
        ->and(Compra::query()->count())->toBe(1)
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('3.000');

    $siete = cacCorregir($this, $compra, [cacLinea($this->arroz, '7', '20')]);
    expect(stockDe($this->sucursal, $this->arroz))->toBe('0.000');

    // Bajo cero (venta sin stock registrado): corregir solo el precio sigue funcionando.
    DB::table('stock_niveles')->where('producto_id', $this->arroz->id)->update(['cantidad' => '-2.000']);
    $final = cacCorregir($this, $siete, [cacLinea($this->arroz, '7', '18')]);
    expect($final->total)->toBe('126.00')->and(stockDe($this->sucursal, $this->arroz))->toBe('-2.000')->and(cacNeto($this))->toBe('-126.00');
});

test('changing from cash to credit, products and branch moves everything to the right place', function () {
    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    $corregida = cacCorregir($this, $compra, [cacLinea($this->alcohol, '1000', '0.05')], [
        'sucursal_id' => $norte->id, 'condicion' => 'credito', 'vencimiento' => '2027-01-28',
    ]);

    expect(stockDe($this->sucursal, $this->arroz))->toBe('0.000')
        ->and(stockDe($norte, $this->alcohol))->toBe('1000.000')
        ->and(cacNeto($this))->toBe('0.00')
        ->and($corregida->cuentaPagar?->saldo_pendiente)->toBe('50.00')
        ->and(cacCosto($this->alcohol))->toBe('0.050000');

    // Una deuda ya vencida conserva su fecha al corregir otra cosa.
    $this->travelTo(CarbonImmutable::parse('2027-02-15 09:00', 'America/La_Paz'));
    $otra = cacCorregir($this, $corregida, [cacLinea($this->alcohol, '1000', '0.04')], ['sucursal_id' => $norte->id, 'condicion' => 'credito', 'vencimiento' => '2027-01-28']);
    expect($otra->vencimiento?->format('Y-m-d'))->toBe('2027-01-28')
        ->and(CuentaPagar::query()->whereNull('anulado_at')->sole()->saldo_pendiente)->toBe('40.00')
        ->and(cacErrores(fn () => cacCorregir($this, $otra, [cacLinea($this->alcohol, '1000', '0.04')], ['sucursal_id' => $norte->id, 'condicion' => 'credito', 'vencimiento' => '2027-01-27'])))
        ->toBe(['El vencimiento no puede ser anterior a hoy.']);
});

test('if the corrected purchase is not valid, the wrong one stays exactly as it was', function (array $extra, string $linea) {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);

    expect(cacErrores(fn () => cacCorregir($this, $compra, [cacLinea($this->arroz, $linea, '20')], $extra)))->not->toBe([])
        ->and($compra->refresh()->estaAnulado())->toBeFalse()
        ->and(Compra::query()->count())->toBe(1)
        ->and(OperacionInventario::query()->count())->toBe(1)
        ->and(stockDe($this->sucursal, $this->arroz))->toBe('10.000')
        ->and(cacNeto($this))->toBe('-200.00');
})->with([
    'sin motivo' => [['motivo' => ''], '10'],
    'sin proveedor' => [['proveedor_id' => null], '10'],
    'cantidad cero' => [[], '0'],
    'mixto que no suma' => [['metodo' => 'mixto', 'efectivo' => '100', 'electronico' => '99.99'], '10'],
]);

/* ---------- Costo promedio ---------- */

test('the average cost ends as if the wrong purchase had never existed, whatever came after', function () {
    cacComprar($this, [cacLinea($this->alcohol, '1000', '0.10')]);
    $mala = cacComprar($this, [cacLinea($this->alcohol, '1000', '0.90')]);
    cacSalida($this, $this->alcohol, '500');
    cacComprar($this, [cacLinea($this->alcohol, '500', '0.40')]);
    expect(cacCosto($this->alcohol))->toBe('0.475000');

    // Corregida a 0,30: (1000 × 0,10 + 1000 × 0,30) / 2000 = 0,20; salen 500; (1500 × 0,20 + 500 × 0,40) / 2000 = 0,25.
    $bien = cacCorregir($this, $mala, [cacLinea($this->alcohol, '1000', '0.30')]);
    expect(cacCosto($this->alcohol))->toBe('0.250000');

    // Y otra vez sobre la corregida, a 0,50: 0,30 y después 0,325.
    $otra = cacCorregir($this, $bien, [cacLinea($this->alcohol, '1000', '0.50')]);
    expect(cacCosto($this->alcohol))->toBe('0.325000');

    // Anulada del todo: 1000 a 0,10; salen 500; (500 × 0,10 + 500 × 0,40) / 1000 = 0,25.
    cacAnular($this, $otra);
    expect(cacCosto($this->alcohol))->toBe('0.250000')->and(stockDe($this->sucursal, $this->alcohol))->toBe('1000.000');
    cacCuadra();
});

test('annulling the only purchase gives back the initial cost, and a hand-written cost is approximated without going negative', function () {
    DB::table('productos')->where('id', $this->alcohol->id)->update(['costo_promedio' => '0.070000']);
    $compra = cacComprar($this, [cacLinea($this->alcohol, '1000', '0.90')]);
    expect(cacCosto($this->alcohol))->toBe('0.900000');
    cacAnular($this, $compra);
    expect(cacCosto($this->alcohol))->toBe('0.070000');

    // El costo cambió por otra vía después de comprar: se quita solo lo que aportó la compra.
    cacSalida($this, $this->alcohol, '1000', 'entrada');
    $otra = cacComprar($this, [cacLinea($this->alcohol, '1000', '0.09')]);
    DB::table('productos')->where('id', $this->alcohol->id)->update(['costo_promedio' => '0.100000']);
    cacAnular($this, $otra);
    expect(cacCosto($this->alcohol))->toBe('0.110000');

    $cara = cacComprar($this, [cacLinea($this->alcohol, '1000', '5')]);
    DB::table('productos')->where('id', $this->alcohol->id)->update(['costo_promedio' => '0.200000']);
    cacAnular($this, $cara);
    expect(cacCosto($this->alcohol))->toBe('0.200000');
});

test('the wrong price is not proposed again and does not count as the last known cost', function () {
    cacComprar($this, [cacLinea($this->alcohol, '1000', '0.10'), cacLinea($this->arroz, '10', '20')]);
    $mala = cacComprar($this, [cacLinea($this->alcohol, '1000', '9'), cacLinea($this->arroz, '10', '200')]);
    cacAnular($this, $mala);

    Livewire::test(NuevaCompra::class)->set('sucursal_id', (string) $this->sucursal->id)
        ->call('agregarProducto', $this->alcohol->id)->call('agregarProducto', $this->arroz->id)
        ->assertSet('lineas.0.costo', '0.10')->assertSet('lineas.1.costo', '20.00');

    DB::table('productos')->where('id', $this->alcohol->id)->update(['costo_promedio' => '0']);
    expect(json_encode(CostosPendientes::de($this->empresa->id, [$this->alcohol->id])))->toContain('0.1')->not->toContain('9.0');
});

/* ---------- Lotes ---------- */

test('with lots the stock leaves the same lot it entered, and a wrong lot number can be corrected', function () {
    $fragancia = cacMateria($this, 'Fragancia', true);
    cacComprar($this, [cacLinea($fragancia, '100', '1', 'F-1')]);
    $mala = cacComprar($this, [cacLinea($fragancia, '40', '1', 'F-2'), cacLinea($fragancia, '10', '1', 'F-1')]);
    expect(cacLotes($this, $fragancia))->toBe(['F-1' => '110.000', 'F-2' => '40.000']);

    $bien = cacCorregir($this, $mala, [cacLinea($fragancia, '40', '1', 'F-3'), cacLinea($fragancia, '10', '1', 'F-1')]);
    expect(cacLotes($this, $fragancia))->toBe(['F-1' => '110.000', 'F-3' => '40.000']);
    cacCuadra();

    cacAnular($this, $bien);
    expect(cacLotes($this, $fragancia))->toBe(['F-1' => '100.000']);
    cacCuadra();

    Livewire::test(TrazabilidadLote::class, ['lote' => Lote::query()->where('numero', 'F-3')->sole()])->assertOk()->assertSee('Anulación de compra')->assertSee('COM-00003');
});

test('a lot that was already used blocks the annulment, not the correction of its price', function () {
    $fragancia = cacMateria($this, 'Fragancia', true);
    cacComprar($this, [cacLinea($fragancia, '100', '1', 'F-1')]);
    $compra = cacComprar($this, [cacLinea($fragancia, '50', '8', 'F-2')]);
    $lote = Lote::query()->where('numero', 'F-2')->sole();
    app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'salida', 'motivo' => 'merma', 'sucursal_id' => $this->sucursal->id, 'nota' => 'Prueba',
        'lineas' => [['producto_id' => $fragancia->id, 'cantidad' => '30', 'lote_id' => $lote->id]], 'clave' => (string) Str::uuid(),
    ]);
    expect(cacLotes($this, $fragancia))->toBe(['F-1' => '100.000', 'F-2' => '20.000'])
        ->and(cacErrores(fn () => cacAnular($this, $compra))[0])->toContain('No se puede anular');

    $bien = cacCorregir($this, $compra, [cacLinea($fragancia, '50', '2', 'F-2')]);
    expect($bien->total)->toBe('100.00')->and(cacLotes($this, $fragancia))->toBe(['F-1' => '100.000', 'F-2' => '20.000']);
    cacCuadra();
});

test('material used before it was registered stays covered once, whatever is corrected', function () {
    $fragancia = cacMateria($this, 'Fragancia', true);
    $primera = cacComprar($this, [cacLinea($fragancia, '5', '4', 'A')]);
    // Producir sin stock registrado (PR de producción): el faltante del lote queda en «Sin lote» bajo cero.
    DB::transaction(fn () => app(LibroStock::class)->aplicar($this->admin, [
        'tipo' => TipoOperacionInventario::Salida, 'motivo' => 'consumo_produccion', 'sucursal_id' => $this->sucursal->id, 'sucursal_destino_id' => null, 'nota' => 'Consumo',
        'clave' => (string) Str::uuid(), 'sin_stock' => [$fragancia->id], 'sin_stock_lotes' => true,
    ], [['sucursal_id' => $this->sucursal->id, 'producto_id' => $fragancia->id, 'cantidad' => '-8', 'nombre' => 'Fragancia']]));
    expect(cacLotes($this, $fragancia))->toBe(['sin lote' => '-3.000']);

    // Solo el precio: sigue faltando lo mismo.
    $precio = cacCorregir($this, $primera, [cacLinea($fragancia, '5', '3', 'A')]);
    expect(cacLotes($this, $fragancia))->toBe(['sin lote' => '-3.000']);
    cacCuadra();

    // En realidad llegaron 8: lo usado de más queda cubierto y no sobra nada.
    $ocho = cacCorregir($this, $precio, [cacLinea($fragancia, '8', '3', 'A')]);
    expect(cacLotes($this, $fragancia))->toBe([])->and(stockDe($this->sucursal, $fragancia))->toBe('0.000');
    cacCuadra();

    // Una compra posterior, corregida en su precio, tampoco mueve los lotes.
    $segunda = cacComprar($this, [cacLinea($fragancia, '10', '3', 'B')]);
    cacCorregir($this, $segunda, [cacLinea($fragancia, '10', '2.50', 'B')]);
    expect(cacLotes($this, $fragancia))->toBe(['B' => '10.000'])
        ->and(cacErrores(fn () => cacAnular($this, $ocho))[0])->toContain('No se puede anular');
    cacCuadra();
});

/* ---------- Permisos y aislamiento ---------- */

test('only who has the permission sees the buttons and can annul or correct, and only in their branch', function () {
    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    $ajena = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['sucursal_id' => $norte->id]);
    $empleado = darExtras(User::factory()->vendedor($this->sucursal)->create(), Permiso::ComprasGestionar);

    $this->actingAs($empleado);
    Livewire::test(Detalle::class, ['compra' => $compra])->assertOk()->assertDontSee('data-test="corregir-compra"', false)->assertDontSee('data-test="anular-compra"', false);
    $this->get(route('compras.crear', ['corrige' => $compra->id]))->assertForbidden();
    Livewire::test(Anular::class, ['volver' => '/'])->call('abrir', 'compra', $compra->id)->assertForbidden();
    expect(fn () => app(AnularCompra::class)->ejecutar($empleado, $compra, ['motivo' => 'Sin permiso']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CorregirCompra::class)->ejecutar($empleado, $compra, ['motivo' => 'Sin permiso'] + cacDatos($this, [cacLinea($this->arroz, '1', '1')])))->toThrow(AuthorizationException::class);

    darExtras($empleado, Permiso::ComprasCorregir);
    Livewire::test(Detalle::class, ['compra' => $compra])->assertSee('data-test="corregir-compra"', false)->assertSee('data-test="anular-compra"', false);
    expect(fn () => app(AnularCompra::class)->ejecutar($empleado, $ajena, ['motivo' => 'Otra sucursal']))->toThrow(AuthorizationException::class);
    // Aunque manipule la petición, no puede mover la compra a una sucursal que no es la suya.
    expect(cacErrores(fn () => app(CorregirCompra::class)->ejecutar($empleado, $compra, ['motivo' => 'Otra sucursal'] + cacDatos($this, [cacLinea($this->arroz, '10', '20')], ['sucursal_id' => $norte->id]))))->not->toBe([])
        ->and($compra->refresh()->estaAnulado())->toBeFalse();
});

test('another company never reaches the purchase', function () {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    [, $intruso] = empresaConAdministradorAparte();
    $this->actingAs($intruso);

    $this->get(route('compras.crear', ['corrige' => $compra->id]))->assertNotFound();
    Livewire::test(Anular::class, ['volver' => '/'])->call('abrir', 'compra', $compra->id)->assertNotFound();
    expect(fn () => app(AnularCompra::class)->ejecutar($intruso, $compra, ['motivo' => 'De otra empresa']))->toThrow(AuthorizationException::class)
        ->and(DB::table('compras')->where('id', $compra->id)->value('anulado_at'))->toBeNull();
});

function empresaConAdministradorAparte(): array
{
    auth()->logout();

    return empresaConAdministrador();
}

/* ---------- Pantallas y reportes ---------- */

test('the Correct button opens the purchase already filled and leaving changes nothing', function () {
    $compra = cacComprar($this, [cacLinea($this->alcohol, '25000', '0.0018'), cacLinea($this->arroz, '10', '28.50')], [
        'referencia' => 'Factura 77', 'condicion' => 'parcial', 'pagado' => '100.50', 'vencimiento' => '2027-01-28', 'metodo' => 'mixto', 'efectivo' => '60.50', 'electronico' => '40',
    ]);
    $this->get(route('compras.ver', $compra))->assertOk()->assertSee(route('compras.crear', ['corrige' => $compra->id]), false);
    $pantalla = Livewire::withQueryParams(['corrige' => (string) $compra->id])->test(NuevaCompra::class)
        ->assertSee('Corregir COM-00001')
        ->assertSet('proveedor_id', (string) $this->proveedor->id)->assertSet('sucursal_id', (string) $this->sucursal->id)
        ->assertSet('referencia', 'Factura 77')->assertSet('condicion', 'parcial')->assertSet('pagado', '100.50')->assertSet('vencimiento', '2027-01-28')
        ->assertSet('metodo', 'mixto')->assertSet('efectivo', '60.50')->assertSet('electronico', '40.00')->assertSet('caja', 'externo')
        ->assertSet('lineas.0.cantidad', '25000')->assertSet('lineas.0.costo', '0.0018')->assertSet('lineas.1.costo', '28.50');
    expect(Compra::query()->count())->toBe(1)->and($compra->refresh()->estaAnulado())->toBeFalse();

    $pantalla->set('lineas.0.costo', '0,0016')
        ->call('revisar')->assertHasErrors('motivo')->assertSet('confirmando', false)
        ->set('motivo', 'Precio del alcohol')
        ->call('revisar')->assertHasNoErrors()->assertSet('confirmando', true)->assertSee('Confirmar corrección')->assertSee('Vuelve lo pagado por COM-00001')
        ->call('confirmar')->assertHasNoErrors()->assertRedirect(route('compras.ver', Compra::query()->latest('id')->firstOrFail()));

    $nueva = Compra::query()->latest('id')->firstOrFail();
    expect($nueva)->total->toBe('325.00')->pagado->toBe('100.50')->corrige_compra_id->toBe($compra->id)
        ->and($compra->refresh()->motivo_anulacion)->toBe('Precio del alcohol')
        ->and(cacNeto($this))->toBe('-100.50');

    $this->get(route('compras.ver', $compra))->assertOk()->assertSee('la reemplaza')->assertSee('COM-00002')->assertSee('Precio del alcohol')->assertDontSee('data-test="corregir-compra"', false);
    $this->get(route('compras.ver', $nueva))->assertOk()->assertSee('Corrige a')->assertSee('COM-00001');
    $this->get(route('compras.imprimir', $compra))->assertOk()->assertSee('ANULADA');
    $this->get(route('compras.imprimir', $nueva))->assertOk()->assertDontSee('ANULADA');
    $this->get(route('compras.crear', ['corrige' => $compra->id]))->assertRedirect(route('compras.ver', $compra));
});

test('the correction screen keeps the lot and the expiry date', function () {
    $fragancia = cacMateria($this, 'Fragancia', true);
    $compra = cacComprar($this, [cacLinea($fragancia, '40', '1.25', 'F-2')]);

    Livewire::withQueryParams(['corrige' => (string) $compra->id])->test(NuevaCompra::class)
        ->assertSet('lineas.0.lote', 'F-2')->assertSet('lineas.0.vencimiento', '31/12/2028')
        ->set('motivo', 'Precio de la fragancia')->set('lineas.0.costo', '1.20')->call('revisar')->call('confirmar')->assertHasNoErrors();
    expect(cacLotes($this, $fragancia))->toBe(['F-2' => '40.000'])->and(Lote::query()->where('producto_id', $fragancia->id)->where('es_regularizacion', false)->count())->toBe(1);
});

test('the Annul button explains what happens and works from the dialog', function () {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')], ['condicion' => 'parcial', 'pagado' => '50', 'vencimiento' => '2027-01-28']);

    Livewire::test(Anular::class, ['volver' => route('compras.ver', $compra)])
        ->call('abrir', 'compra', $compra->id)
        ->assertSee('Anular compra COM-00001')->assertSee('Hoy se registra la entrada (devolución) de Bs 50,00.')->assertSee('Su deuda de Bs 150,00 queda anulada.')
        ->assertSet('caja', 'externo')
        ->call('confirmar')->assertHasErrors('motivo')
        ->set('motivo', 'Se registró dos veces')->call('confirmar')->assertHasNoErrors()->assertRedirect(route('compras.ver', $compra));
    expect($compra->refresh()->estaAnulado())->toBeTrue();

    $usada = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    cacSalida($this, $this->arroz, '1');
    Livewire::test(Anular::class, ['volver' => '/'])->call('abrir', 'compra', $usada->id)->set('motivo', 'Se registró dos veces')->call('confirmar')
        ->assertHasErrors('lineas')->assertSee('No se puede anular: ya se usó')->assertNoRedirect();
});

test('annulled purchases stay in the history but never add up', function () {
    $mala = cacComprar($this, [cacLinea($this->alcohol, '1000', '0.90')]);
    cacCorregir($this, $mala, [cacLinea($this->alcohol, '1000', '0.30')], ['proveedor_id' => $this->otroProveedor->id]);
    $duplicada = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    cacAnular($this, $duplicada);

    expect(ListadoCompras::totales($this->empresa->id, Periodo::dia('2026-12-28')))->toBe(['total' => '300.00', 'cantidad' => 1])
        ->and(ListadoProveedores::resumen($this->empresa->id, Periodo::dia('2026-12-28'))['con_compras'])->toBe(1);
    Livewire::test(Lista::class)->assertSee('COM-00001')->assertSee('COM-00002')->assertSee('COM-00003')->assertSee('Anulada')->assertViewHas('registradas', 1);
    Livewire::test(ProveedorFicha::class, ['proveedor' => $this->proveedor])->assertSee('Bs 0,00')->assertDontSee('COM-00001');
    Livewire::test(ProveedorFicha::class, ['proveedor' => $this->otroProveedor])->assertSee('Bs 300,00')->assertSee('COM-00002');

    $csv = $this->get(route('compras.exportar'))->assertOk()->streamedContent();
    expect(substr_count($csv, 'Anulada'))->toBe(2)->and(substr_count($csv, 'Vigente'))->toBe(1);
});

test('Agente Mozi ignores annulled purchases and names the money that came back', function () {
    $mala = cacComprar($this, [cacLinea($this->alcohol, '1000', '0.90')]);
    cacCorregir($this, $mala, [cacLinea($this->alcohol, '1000', '0.30')], ['proveedor_id' => $this->otroProveedor->id]);
    $consulta = fn (array $argumentos): array => (new ConsultaDatos(new CatalogoDatos(ContextoAgente::desde($this->admin))))->ejecutar($argumentos)['filas'];

    expect($consulta(['source' => 'compras', 'fields' => ['compra', 'total']]))->toHaveCount(1)
        ->and(json_encode($consulta(['source' => 'productos_comprados', 'group_by' => ['producto'], 'measures' => ['conteo']])))->toContain('1')->not->toContain('2')
        ->and(json_encode($consulta(['source' => 'dinero', 'fields' => ['concepto', 'documento', 'monto_con_signo']]), JSON_UNESCAPED_UNICODE))
        ->toContain('anulación de compra')->toContain('900.00')->toContain('-300.00');
    $proveedores = collect($consulta(['source' => 'proveedores', 'fields' => ['nombre', 'compras']]))->pluck('compras', 'nombre');
    expect((int) $proveedores['Químicos del Oriente'])->toBe(0)->and((int) $proveedores['Droguería Sur'])->toBe(1);
});

test('the database refuses half-annulled purchases and going back while there are annulled ones', function () {
    $compra = cacComprar($this, [cacLinea($this->arroz, '10', '20')]);
    expect(fn () => DB::table('compras')->where('id', $compra->id)->update(['anulado_at' => now()]))->toThrow(QueryException::class);
    cacAnular($this, $compra);
    $migracion = require database_path('migrations/2026_12_29_130000_anular_y_corregir_compras.php');

    expect(fn () => $migracion->down())->toThrow(RuntimeException::class)
        ->and(fn () => $compra->refresh()->forceFill(['total' => '1.00'])->save())->toThrow(LogicException::class);
});
