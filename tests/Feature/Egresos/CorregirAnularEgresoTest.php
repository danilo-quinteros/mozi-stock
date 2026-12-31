<?php

use App\Domain\AgenteMozi\ContextoAgente;
use App\Domain\AgenteMozi\Datos\CatalogoDatos;
use App\Domain\AgenteMozi\Datos\ConsultaDatos;
use App\Domain\AgenteMozi\Herramientas\GastosOperativos;
use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Caja\Consultas\ReporteCaja;
use App\Domain\CuentasPagar\Actions\AnularPagoCuenta;
use App\Domain\CuentasPagar\Actions\RegistrarPagoCuenta;
use App\Domain\Egresos\Actions\AnularEgreso;
use App\Domain\Egresos\Actions\CorregirEgreso;
use App\Domain\Egresos\Actions\RegistrarEgreso;
use App\Domain\Egresos\Consultas\ListadoEgresos;
use App\Domain\Reportes\Consultas\Cobros;
use App\Domain\Reportes\Periodo;
use App\Enums\Permiso;
use App\Livewire\Cuentas\Anular;
use App\Livewire\Egresos\Panel;
use App\Livewire\Reportes\Panel as Reportes;
use App\Models\Auditoria;
use App\Models\CategoriaEgreso;
use App\Models\CuentaPagar;
use App\Models\Egreso;
use App\Models\MovimientoCaja;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Corregir y anular egresos (decisión del propietario, 29/12/2026): nada se borra ni se edita; anular devuelve el dinero
 * y anula la deuda, y corregir hace eso y registra el egreso corregido en una sola operación.
 */

/** @param array<string, mixed> $extra */
function caeDatos(object $t, array $extra = []): array
{
    return $extra + [
        'sucursal_id' => $t->sucursal->id, 'categoria_id' => $t->alquiler->id, 'descripcion' => 'Alquiler de diciembre', 'metodo' => 'efectivo',
        'monto' => '2000', 'externo' => true, 'clave' => (string) Str::uuid(),
    ];
}

function caeGastar(object $t, array $extra = []): Egreso
{
    return app(RegistrarEgreso::class)->ejecutar($t->admin, caeDatos($t, $extra));
}

function caeAnular(object $t, Egreso $egreso, array $extra = []): Egreso
{
    return app(AnularEgreso::class)->ejecutar($t->admin, $egreso, $extra + ['motivo' => 'Se registró dos veces', 'externo' => true]);
}

function caeCorregir(object $t, Egreso $egreso, array $extra = []): Egreso
{
    return app(CorregirEgreso::class)->ejecutar($t->admin, $egreso, caeDatos($t, $extra) + ['motivo' => 'El monto']);
}

/** @return list<string> */
function caeErrores(callable $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return array_values(array_merge(...array_values($e->errors())));
    }

    return [];
}

function caeNeto(object $t): string
{
    return Cobros::resumen($t->empresa->id, Periodo::rango('2026-12-01', '2026-12-31'))['neto'];
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', 'America/La_Paz'));
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->actingAs($this->admin);
    $this->alquiler = CategoriaEgreso::query()->create(['nombre' => 'Local']);
    $this->servicios = CategoriaEgreso::query()->create(['nombre' => 'Internet y luz']);
    $this->proveedor = Proveedor::query()->create(['nombre' => 'Inmobiliaria Sur']);
});

/* ---------- Anular ---------- */

test('annulling a paid expense returns the money today and leaves the original day as it was', function () {
    $egreso = caeGastar($this, ['metodo' => 'mixto', 'efectivo' => '1500.50', 'electronico' => '499.50']);

    $this->travelTo(CarbonImmutable::parse('2026-12-29 09:00', 'America/La_Paz'));
    $anulado = caeAnular($this, $egreso);
    // Doble clic o reintento: no hace nada más.
    caeAnular($this, $egreso->refresh());
    $hoy = Periodo::dia('2026-12-29');

    expect($anulado)->estaAnulado()->toBeTrue()->motivo_anulacion->toBe('Se registró dos veces')->anulado_por->toBe($this->admin->id)
        ->and(MovimientoCaja::query()->where('origen_tipo', 'anulacion_egreso')->get()->map->only(['sentido', 'metodo', 'monto', 'origen_id'])->all())
        ->toEqualCanonicalizing([
            ['sentido' => 'ingreso', 'metodo' => 'efectivo', 'monto' => '1500.50', 'origen_id' => $egreso->id],
            ['sentido' => 'ingreso', 'metodo' => 'electronico', 'monto' => '499.50', 'origen_id' => $egreso->id],
        ])
        ->and(caeNeto($this))->toBe('0.00')
        ->and(Cobros::resumen($this->empresa->id, Periodo::dia('2026-12-28'))['neto'])->toBe('-2000.00')
        ->and(Cobros::resumen($this->empresa->id, $hoy)['neto'])->toBe('2000.00')
        ->and(Auditoria::query()->where('accion', 'egreso.anulado')->count())->toBe(1);

    // La caja lo muestra con su nombre, también en el arqueo.
    $fila = Cobros::detalle($this->empresa->id, $hoy)->sole();
    expect(Cobros::concepto($fila))->toBe('Devolución de egreso anulado')->and(Cobros::referencia($fila))->toBe('EGR-00001')
        ->and($fila->cliente)->toBe('Alquiler de diciembre')->and((string) $fila->total)->toBe('2000.00')
        ->and(ReporteCaja::describir(ReporteCaja::movimientos($this->empresa->id, $hoy)->sole()))
        ->toBe(['concepto' => 'Anulación de egreso', 'referencia' => 'EGR-00001', 'detalle' => 'Local · Alquiler de diciembre']);
});

test('annulling an unpaid expense annuls its debt and moves no money; a partial one returns only what was paid', function () {
    $deuda = ['proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28'];
    $pendiente = caeGastar($this, ['condicion' => 'pendiente', 'metodo' => null] + $deuda);
    $parcial = caeGastar($this, ['condicion' => 'parcial', 'pagado' => '350.35'] + $deuda);

    caeAnular($this, $pendiente);
    expect(DB::table('movimientos_caja')->where('origen_tipo', 'anulacion_egreso')->count())->toBe(0);
    caeAnular($this, $parcial);

    expect(CuentaPagar::query()->whereNull('anulado_at')->count())->toBe(0)
        ->and(CuentaPagar::query()->pluck('motivo_anulacion')->unique()->all())->toBe(['Se registró dos veces'])
        ->and(MovimientoCaja::query()->where('origen_tipo', 'anulacion_egreso')->sole()->monto)->toBe('350.35')
        ->and(caeNeto($this))->toBe('0.00');
});

test('a debt with payments has to be cleared first, then the expense can be annulled', function () {
    $egreso = caeGastar($this, ['condicion' => 'pendiente', 'metodo' => null, 'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28']);
    $pago = app(RegistrarPagoCuenta::class)->ejecutar($this->admin, $egreso->cuentaPagar, [
        'sucursal_id' => $this->sucursal->id, 'metodo' => 'electronico', 'monto' => '80', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    $aviso = 'Su deuda CXP-00001 ya tiene pagos. Anúlalos primero en Cuentas por pagar y vuelve a intentarlo.';

    expect(caeErrores(fn () => caeAnular($this, $egreso)))->toBe([$aviso])
        ->and(caeErrores(fn () => caeCorregir($this, $egreso, ['monto' => '200'])))->toBe([$aviso])
        ->and(Egreso::query()->count())->toBe(1);
    Livewire::test(Panel::class)->call('ver', $egreso->id)->assertSee($aviso)->assertDontSee('data-test="corregir-egreso"', false)
        ->call('corregir')->assertSet('formEgreso', false);

    app(AnularPagoCuenta::class)->ejecutar($this->admin, $pago, ['motivo' => 'Egreso equivocado', 'externo' => true]);
    expect(caeAnular($this, $egreso->refresh())->estaAnulado())->toBeTrue()->and(caeNeto($this))->toBe('0.00');
});

test('cash paid from a till returns to an open shift; without one the user has to choose', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '3000');
    $egreso = caeGastar($this, ['externo' => false, 'turno_id' => $turno->id]);
    caeAnular($this, $egreso, ['externo' => false, 'turno_id' => $turno->id]);

    expect(MovimientoCaja::query()->where('origen_tipo', 'anulacion_egreso')->sole()->only(['turno_caja_id', 'monto']))->toBe(['turno_caja_id' => $turno->id, 'monto' => '2000.00'])
        ->and($turno->refresh()->efectivoEnCaja())->toBe('3000.00');

    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $otro = caeGastar($this, ['sucursal_id' => $norte->id]);
    expect(caeErrores(fn () => caeAnular($this, $otro, ['externo' => false])))->not->toBe([])
        ->and($otro->refresh()->estaAnulado())->toBeFalse();
});

/* ---------- Corregir ---------- */

test('correcting an expense replaces it in one step and a repeated click counts once', function () {
    $malo = caeGastar($this);
    $datos = ['motivo' => 'El monto'] + caeDatos($this, ['monto' => '200.10', 'categoria_id' => $this->servicios->id, 'proveedor_id' => $this->proveedor->id, 'descripcion' => 'Internet']);
    $bueno = app(CorregirEgreso::class)->ejecutar($this->admin, $malo, $datos);
    $repetido = app(CorregirEgreso::class)->ejecutar($this->admin, $malo->refresh(), $datos);

    expect($repetido->id)->toBe($bueno->id)
        ->and(Egreso::query()->count())->toBe(2)
        ->and($bueno->refresh())->codigo()->toBe('EGR-00002')->monto->toBe('200.10')->descripcion->toBe('Internet')->corrige_egreso_id->toBe($malo->id)
        ->and($malo->refresh())->estaAnulado()->toBeTrue()->monto->toBe('2000.00')->motivo_anulacion->toBe('El monto')
        ->and($malo->reemplazo->id)->toBe($bueno->id)
        ->and(caeNeto($this))->toBe('-200.10')
        ->and(ListadoEgresos::total($this->empresa->id, Periodo::hoy()))->toBe('200.10')
        ->and(Auditoria::query()->where('accion', 'egreso.corregido')->count())->toBe(1);

    // Ya corregido: no se corrige otra vez, pero el nuevo sí.
    expect(caeErrores(fn () => caeCorregir($this, $malo)))->toBe(['El egreso EGR-00001 ya se corrigió: lo reemplaza EGR-00002.'])
        ->and(caeCorregir($this, $bueno, ['monto' => '210'])->corrige_egreso_id)->toBe($bueno->id)
        ->and(caeNeto($this))->toBe('-210.00');
});

test('changing from cash to unpaid, and the branch, moves everything to the right place', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '3000');
    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $malo = caeGastar($this, ['externo' => false, 'turno_id' => $turno->id]);
    $pendiente = caeCorregir($this, $malo, ['condicion' => 'pendiente', 'metodo' => null, 'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28', 'externo' => false, 'turno_id' => $turno->id]);

    expect($turno->refresh()->efectivoEnCaja())->toBe('3000.00')
        ->and($pendiente->cuentaPagar)->saldo_pendiente->toBe('2000.00')
        ->and(caeNeto($this))->toBe('0.00');

    $enNorte = caeCorregir($this, $pendiente, ['sucursal_id' => $norte->id]);
    expect($enNorte->sucursal_id)->toBe($norte->id)
        ->and(CuentaPagar::query()->whereNull('anulado_at')->count())->toBe(0)
        ->and(caeNeto($this))->toBe('-2000.00')
        ->and($turno->refresh()->efectivoEnCaja())->toBe('3000.00');
});

test('an overdue debt can be corrected without inventing another date', function () {
    $egreso = caeGastar($this, ['condicion' => 'pendiente', 'metodo' => null, 'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2026-12-28']);
    $this->travelTo(CarbonImmutable::parse('2026-12-29 09:00', 'America/La_Paz'));
    $datos = ['condicion' => 'pendiente', 'metodo' => null, 'proveedor_id' => $this->proveedor->id, 'monto' => '200'];

    expect(caeErrores(fn () => caeCorregir($this, $egreso, $datos + ['vencimiento' => '2026-12-27'])))->toBe(['El vencimiento no puede ser anterior a hoy.'])
        ->and(caeCorregir($this, $egreso, $datos + ['vencimiento' => '2026-12-28'])->cuentaPagar->vencimiento->format('Y-m-d'))->toBe('2026-12-28');
});

test('if the corrected expense is not valid, the wrong one stays exactly as it was', function (array $extra) {
    $malo = caeGastar($this);

    expect(caeErrores(fn () => caeCorregir($this, $malo, $extra)))->not->toBe([])
        ->and($malo->refresh()->estaAnulado())->toBeFalse()
        ->and(Egreso::query()->count())->toBe(1)
        ->and(caeNeto($this))->toBe('-2000.00');
})->with([
    'sin monto' => [['monto' => '0']],
    'más de 2 decimales' => [['monto' => '10.005']],
    'sin categoría' => [['categoria_id' => null]],
    'pendiente sin proveedor' => [['condicion' => 'pendiente', 'metodo' => null, 'vencimiento' => '2027-01-28']],
    'sin motivo' => [['motivo' => ' ']],
    'sin turno abierto' => [['externo' => false]],
]);

test('a key that belongs to another expense never annuls the wrong one', function () {
    $otro = caeGastar($this, ['monto' => '50']);
    $malo = caeGastar($this);

    expect(caeErrores(fn () => caeCorregir($this, $malo, ['clave' => $otro->clave_idempotencia])))->toBe(['El egreso no tiene una clave válida. Recarga la página.'])
        ->and($malo->refresh()->estaAnulado())->toBeFalse();
});

/* ---------- Permiso y alcance ---------- */

test('only who has the permission sees the buttons and can annul or correct, and only in their branch', function () {
    $norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Norte']);
    $egreso = caeGastar($this);
    $ajeno = caeGastar($this, ['sucursal_id' => $norte->id]);
    $empleado = darExtras(User::factory()->vendedor($this->sucursal)->create(), Permiso::EgresosGestionar);

    $this->actingAs($empleado);
    Livewire::test(Panel::class)->call('ver', $egreso->id)->assertOk()->assertSee('pide a un administrador')
        ->assertDontSee('data-test="corregir-egreso"', false)->assertDontSee('data-test="anular-egreso"', false)
        ->call('corregir')->assertForbidden();
    // Tampoco ve el detalle de un egreso de otra sucursal.
    Livewire::test(Panel::class)->call('ver', $ajeno->id)->assertForbidden();
    Livewire::test(Anular::class, ['volver' => '/'])->call('abrir', 'egreso', $egreso->id)->assertForbidden();
    expect(fn () => app(AnularEgreso::class)->ejecutar($empleado, $egreso, ['motivo' => 'Sin permiso']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CorregirEgreso::class)->ejecutar($empleado, $egreso, ['motivo' => 'Sin permiso'] + caeDatos($this)))->toThrow(AuthorizationException::class);

    darExtras($empleado, Permiso::EgresosCorregir);
    Livewire::test(Panel::class)->call('ver', $egreso->id)->assertSee('data-test="corregir-egreso"', false)->assertSee('data-test="anular-egreso"', false);
    expect(fn () => app(AnularEgreso::class)->ejecutar($empleado, $ajeno, ['motivo' => 'Otra sucursal']))->toThrow(AuthorizationException::class)
        // Aunque manipule la petición, no puede mover el egreso a una sucursal que no es la suya.
        ->and(caeErrores(fn () => app(CorregirEgreso::class)->ejecutar($empleado, $egreso, ['motivo' => 'Otra sucursal'] + caeDatos($this, ['sucursal_id' => $norte->id]))))->not->toBe([])
        ->and($egreso->refresh()->estaAnulado())->toBeFalse();
});

test('another company never reaches the expense', function () {
    $egreso = caeGastar($this);
    auth()->logout();
    [, $intruso] = empresaConAdministrador();
    $this->actingAs($intruso);

    Livewire::test(Panel::class)->call('ver', $egreso->id)->assertNotFound();
    Livewire::test(Anular::class, ['volver' => '/'])->call('abrir', 'egreso', $egreso->id)->assertNotFound();
    expect(fn () => app(AnularEgreso::class)->ejecutar($intruso, $egreso, ['motivo' => 'De otra empresa']))->toThrow(AuthorizationException::class)
        ->and(DB::table('egresos')->where('id', $egreso->id)->value('anulado_at'))->toBeNull();
});

/* ---------- Pantallas y reportes ---------- */

test('the Correct button opens the expense already filled and closing changes nothing', function () {
    $malo = caeGastar($this, ['condicion' => 'parcial', 'pagado' => '100.50', 'metodo' => 'mixto', 'efectivo' => '60.50', 'electronico' => '40',
        'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28']);
    $pantalla = Livewire::test(Panel::class)->call('ver', $malo->id)->call('corregir')
        ->assertSet('viendoId', null)->assertSet('formEgreso', true)->assertSee('Corregir EGR-00001')->assertSee('Vuelve lo pagado por EGR-00001')
        ->assertSet('categoria_id', (string) $this->alquiler->id)->assertSet('sucursal_id', (string) $this->sucursal->id)->assertSet('descripcion', 'Alquiler de diciembre')
        ->assertSet('proveedor_id', (string) $this->proveedor->id)->assertSet('monto', '2000.00')->assertSet('condicion', 'parcial')->assertSet('pagado', '100.50')
        ->assertSet('vencimiento', '2027-01-28')->assertSet('metodo', 'mixto')->assertSet('efectivo', '60.50')->assertSet('electronico', '40.00')->assertSet('caja', 'externo');

    // Cerrar no cambia nada y un egreso nuevo empieza vacío.
    $pantalla->call('cerrar')->call('nuevoEgreso')->assertSet('corrigeId', null)->assertSet('monto', '')->assertDontSee('¿Qué estaba mal?');
    expect(Egreso::query()->count())->toBe(1)->and($malo->refresh()->estaAnulado())->toBeFalse();

    $pantalla->call('cerrar')->call('ver', $malo->id)->call('corregir')->set('monto', '200,50')
        ->call('registrarEgreso')->assertHasErrors('motivo')
        ->set('motivo', 'El monto')->call('registrarEgreso')->assertHasNoErrors()->assertSet('formEgreso', false)
        ->assertSet('aviso', 'EGR-00002 registrado: reemplaza a EGR-00001, que quedó anulado.');
    expect(Egreso::query()->latest('id')->firstOrFail())->monto->toBe('200.50')->pagado->toBe('100.50')->corrige_egreso_id->toBe($malo->id)
        ->and(caeNeto($this))->toBe('-100.50');

    $pantalla->call('ver', $malo->id)->assertSee('lo reemplaza')->assertSee('EGR-00002')->assertSee('El monto')->assertDontSee('data-test="corregir-egreso"', false)
        ->call('ver', Egreso::query()->latest('id')->firstOrFail()->id)->assertSee('Corrige a')->assertSee('data-test="corregir-egreso"', false);
});

test('an inactive category or supplier is not offered again and has to be chosen', function () {
    $egreso = caeGastar($this, ['proveedor_id' => $this->proveedor->id]);
    $this->alquiler->forceFill(['activa' => false])->save();
    $this->proveedor->forceFill(['activo' => false])->save();

    Livewire::test(Panel::class)->call('ver', $egreso->id)->call('corregir')->assertSet('categoria_id', null)->assertSet('proveedor_id', null)
        ->set('motivo', 'El monto')->call('registrarEgreso')->assertHasErrors('categoria_id');
    expect($egreso->refresh()->estaAnulado())->toBeFalse();
});

test('the till for the returned cash is asked even if the corrected expense uses none, and the warning only counts the difference', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sucursal->cajaPrincipal(), '2000');
    $egreso = caeGastar($this, ['externo' => false, 'turno_id' => $turno->id]);

    // La caja quedó en 0: corregir a 1.900 devuelve 2.000 y saca 1.900; a 2.100 sí falta.
    Livewire::test(Panel::class)->call('ver', $egreso->id)->call('corregir')->assertSet('caja', (string) $turno->id)
        ->set('monto', '1900')->assertViewHas('avisoCaja', null)
        ->set('monto', '2100')->assertViewHas('avisoCaja', fn (?array $aviso): bool => $aviso !== null && $aviso['quedaria'] === '-100.00')
        ->set('metodo', 'electronico')->assertSee('Caja del efectivo')->assertViewHas('avisoCaja', null)
        ->set('condicion', 'pendiente')->assertSee('Caja del efectivo');
});

test('the Annul button explains what happens and works from the dialog', function () {
    $egreso = caeGastar($this, ['condicion' => 'parcial', 'pagado' => '50', 'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28']);
    Livewire::test(Panel::class)->call('ver', $egreso->id)->call('anular')->assertSet('viendoId', null)->assertDispatched('anular', tipo: 'egreso', id: $egreso->id);

    Livewire::test(Anular::class, ['volver' => route('egresos.index')])
        ->call('abrir', 'egreso', $egreso->id)
        ->assertSee('Anular egreso EGR-00001')->assertSee('Hoy se registra la entrada (devolución) de Bs 50,00.')->assertSee('Su deuda de Bs 1.950,00 queda anulada.')
        ->assertDontSee('stock')->assertSet('caja', 'externo')
        ->call('confirmar')->assertHasErrors('motivo')
        ->set('motivo', 'Se registró dos veces')->call('confirmar')->assertHasNoErrors()->assertRedirect(route('egresos.index'));
    expect($egreso->refresh()->estaAnulado())->toBeTrue();
    $this->get(route('egresos.index'))->assertOk()->assertSee('Egreso EGR-00001 anulado.');
});

test('annulled expenses stay in the list and in the CSV but never add up', function () {
    caeCorregir($this, caeGastar($this), ['monto' => '300']);
    caeAnular($this, caeGastar($this, ['monto' => '75']));

    expect(ListadoEgresos::total($this->empresa->id, Periodo::hoy()))->toBe('300.00');
    Livewire::test(Panel::class)->assertSee('Anulado')->assertViewHas('delMes', '300.00')->assertViewHas('deHoy', '300.00')
        ->assertViewHas('egresos', fn ($egresos): bool => $egresos->total() === 3)
        ->assertViewHas('categorias', fn ($categorias): bool => (int) $categorias->firstWhere('nombre', 'Local')->egresos_count === 1);

    $csv = $this->get(route('egresos.exportar'))->assertOk()->streamedContent();
    expect(substr_count($csv, 'Anulado'))->toBe(2)->and(substr_count($csv, 'Vigente'))->toBe(1);
});

test('Agente Mozi ignores annulled expenses and names the money that came back', function () {
    caeCorregir($this, caeGastar($this), ['monto' => '300']);
    $contexto = ContextoAgente::desde($this->admin);
    $consulta = fn (array $argumentos): array => (new ConsultaDatos(new CatalogoDatos($contexto)))->ejecutar($argumentos)['filas'];

    expect($consulta(['source' => 'egresos', 'fields' => ['egreso', 'monto']]))->toHaveCount(1)
        ->and(json_encode($consulta(['source' => 'dinero', 'fields' => ['concepto', 'documento', 'monto_con_signo']]), JSON_UNESCAPED_UNICODE))
        ->toContain('anulación de gasto')->toContain('EGR-00001')->toContain('2000.00')->toContain('-300.00');
    $gastos = json_encode(app(GastosOperativos::class)->ejecutar($contexto, []), JSON_UNESCAPED_UNICODE);
    expect($gastos)->toContain('300.00')->not->toContain('EGR-00001')->not->toContain('2000.00');
});

test('money a supplier or an expense gives back is never a collection from customers', function () {
    $cuenta = caeGastar($this, ['condicion' => 'pendiente', 'metodo' => null, 'proveedor_id' => $this->proveedor->id, 'vencimiento' => '2027-01-28'])->cuentaPagar;
    $pago = app(RegistrarPagoCuenta::class)->ejecutar($this->admin, $cuenta, [
        'sucursal_id' => $this->sucursal->id, 'metodo' => 'electronico', 'monto' => '777', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
    app(AnularPagoCuenta::class)->ejecutar($this->admin, $pago, ['motivo' => 'Transferencia rechazada', 'externo' => true]);
    caeAnular($this, caeGastar($this, ['monto' => '555']));
    $hoy = Periodo::hoy();
    $resumen = Cobros::resumen($this->empresa->id, $hoy);

    // Entra a la caja y a su neto, con cada devolución en su lista...
    expect($resumen['total'])->toBe('1332.00')->and($resumen['neto'])->toBe('0.00')
        ->and(Cobros::detalle($this->empresa->id, $hoy)->get()->map(fn (stdClass $f): string => Cobros::concepto($f))->all())
        ->toEqualCanonicalizing(['Devolución de pago anulado', 'Devolución de egreso anulado'])
        // ...pero no a lo cobrado.
        ->and($resumen['cobrado']['total'])->toBe('0.00')
        ->and(Cobros::porDia($this->empresa->id, $hoy))->toBe([])
        ->and((string) Cobros::porSucursal($this->empresa->id, $hoy)[0]->cobrado)->toBe('0.00')
        ->and(Cobros::detalle($this->empresa->id, $hoy, soloCobros: true)->count())->toBe(0);
    Livewire::test(Reportes::class)->set('pestana', 'cobros')->assertViewHas('cobros', fn (array $cobros): bool => $cobros['total'] === '0.00')
        ->assertDontSee('Devolución de pago anulado');
    guiaTerminada($this->empresa);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Bs 1.332,00')->assertDontSee('Bs 777,00');
});

test('the printed cash report works when the server has the expenses table in another collation', function () {
    caeAnular($this, caeGastar($this));
    caeAnular($this, caeGastar($this, ['descripcion' => 'Con proveedor', 'monto' => '350.50', 'proveedor_id' => $this->proveedor->id]));
    $columnas = ['id', 'proveedor_id', 'numero', 'descripcion', 'categoria_egreso_id', 'metodo', 'motivo_anulacion'];
    $filas = DB::table('egresos')->get($columnas)->map(fn (stdClass $f): array => (array) $f)->all();

    // Tapa a la tabla real solo en esta conexión y, por ser temporal, no confirma la transacción de la prueba.
    DB::statement('CREATE TEMPORARY TABLE egresos (id BIGINT UNSIGNED PRIMARY KEY, proveedor_id BIGINT UNSIGNED NULL, numero INT UNSIGNED, descripcion VARCHAR(200),
        categoria_egreso_id BIGINT UNSIGNED, metodo VARCHAR(20) NULL, motivo_anulacion VARCHAR(200) NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');

    try {
        DB::table('egresos')->insert($filas);

        expect(Cobros::detalle($this->empresa->id, Periodo::hoy())->pluck('cliente')->all())->toEqualCanonicalizing(['Alquiler de diciembre', 'Inmobiliaria Sur']);
        $this->get(route('caja.imprimir', ['fecha' => '2026-12-28', 'sucursal' => $this->sucursal->id]))->assertOk()
            ->assertSee('Devolución de egreso anulado')->assertSee('Alquiler de diciembre')->assertSee('Inmobiliaria Sur');
    } finally {
        DB::statement('DROP TEMPORARY TABLE egresos');
    }
});

test('the database refuses half-annulled expenses and going back while there are annulled ones', function () {
    $egreso = caeGastar($this);
    expect(fn () => DB::table('egresos')->where('id', $egreso->id)->update(['anulado_at' => now()]))->toThrow(QueryException::class);
    caeAnular($this, $egreso);
    $migracion = require database_path('migrations/2026_12_29_140000_anular_y_corregir_egresos.php');

    expect(fn () => $migracion->down())->toThrow(RuntimeException::class)
        ->and(fn () => $egreso->refresh()->forceFill(['monto' => '1.00'])->save())->toThrow(LogicException::class);
});
