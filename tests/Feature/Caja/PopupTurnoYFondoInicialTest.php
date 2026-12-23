<?php

use App\Domain\Caja\Actions\AbrirTurnoCaja;
use App\Domain\Caja\Actions\CerrarTurnoCaja;
use App\Domain\Caja\Actions\CorregirFondoInicial;
use App\Domain\Caja\Actions\GuardarCaja;
use App\Domain\Ventas\Actions\VenderEnPos;
use App\Livewire\Caja\Arqueo;
use App\Livewire\Caja\ControlCajaTopbar;
use App\Models\Auditoria;
use App\Models\MovimientoCaja;
use App\Models\Sucursal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Decisión del propietario (23/12/2026): la caja de la barra superior abre para todos el popup del turno, con «Ir a la
 * caja», que lleva a Mi caja (la vista del vendedor) también a quien supervisa. El fondo inicial de un turno abierto
 * solo lo modifican el administrador y el encargado, y queda registrado quién lo cambió.
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->actingAs($this->admin);
    $this->central = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Central']);
    $this->sur = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Sur']);
    $this->caja = $this->central->cajaPrincipal();
    $this->caja->update(['nombre' => 'Caja Central']);
    $this->vendedora = User::factory()->vendedor($this->central)->create(['name' => 'Ana Rojas', 'caja_id' => $this->caja->id]);
    $this->encargado = User::factory()->encargado($this->central)->create(['name' => 'Eva Paz']);
});

/** Venta en efectivo de una unidad de Bs 20 en la caja. */
function venderVeinte(User $actor, Sucursal $sucursal, int $cajaId): void
{
    $producto = productoDe($sucursal->empresa, ['nombre' => 'Aceite '.Str::random(5), 'precio_consumidor' => '20.00', 'controla_stock' => false]);
    app(VenderEnPos::class)->ejecutar($actor, [
        'sucursal_id' => $sucursal->id, 'cliente_id' => null, 'caja_id' => $cajaId,
        'lineas' => [['producto_id' => $producto->id, 'cantidad' => '1', 'tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => '0']],
        'descuento_global_tipo' => 'bs', 'descuento_global_valor' => '0', 'clave' => (string) Str::uuid(),
    ], ['metodo' => 'efectivo', 'en_cuotas' => false, 'cuota_inicial' => null, 'efectivo' => null, 'electronico' => null, 'clave' => (string) Str::uuid()]);
}

test('la caja de la barra abre el popup del turno con «Ir a la caja» para administrador, encargado y vendedor', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->vendedora, $this->caja, '100.00');
    $deSupervisor = route('caja', ['vista' => 'mi-caja', 'caja' => $this->caja->id]);

    foreach ([[$this->admin, $deSupervisor], [$this->encargado, $deSupervisor], [$this->vendedora, route('caja')]] as [$usuario, $enlace]) {
        Livewire::actingAs($usuario)->test(ControlCajaTopbar::class)
            ->assertDontSee('Arqueo · Turno #'.$turno->id)
            ->call('verTurno')
            ->assertSee('Arqueo · Turno #'.$turno->id)
            ->assertSee('Abrió Ana Rojas')
            ->assertSee('Bs 100,00')
            ->assertSee('Ir a la caja')
            ->assertSeeHtml('href="'.e($enlace).'"')
            ->call('cerrarDetalleTurno')
            ->assertDontSee('Arqueo · Turno #'.$turno->id);
    }
});

test('con la caja cerrada el popup lo dice y ofrece abrirla o ir a la caja', function () {
    foreach ([$this->admin, $this->vendedora] as $usuario) {
        Livewire::actingAs($usuario)->test(ControlCajaTopbar::class)
            ->call('verTurno')
            ->assertSet('modalTurnoAbierto', true)
            ->assertSee('La caja está cerrada')
            ->assertSee('Ir a la caja')
            ->call('abrirModalApertura')
            ->assertSet('modalTurnoAbierto', false)
            ->assertSet('modalAperturaAbierto', true);
    }
});

test('el popup no muestra al vendedor los importes del turno individual de otra persona', function () {
    $individual = app(GuardarCaja::class)->crear($this->admin, ['sucursal_id' => $this->central->id, 'nombre' => 'Caja 2', 'modalidad' => 'individual']);
    $beto = User::factory()->vendedor($this->central)->create(['name' => 'Beto Luna', 'caja_id' => $individual->id]);
    $carla = User::factory()->vendedor($this->central)->create(['caja_id' => $individual->id]);
    $turno = app(AbrirTurnoCaja::class)->ejecutar($beto, $individual, '777.00');

    Livewire::actingAs($carla)->test(ControlCajaTopbar::class)
        ->call('verTurno')
        ->assertSee('Tu caja tiene un turno individual de otra persona')
        ->assertSee('Beto Luna')
        ->assertDontSee('777,00')
        ->assertDontSee('Arqueo · Turno #'.$turno->id);
});

test('«Ir a la caja» muestra Mi caja a quien supervisa y el menú sigue abriendo Caja y arqueo', function () {
    app(AbrirTurnoCaja::class)->ejecutar($this->vendedora, $this->caja, '100.00');
    venderVeinte($this->admin, $this->central, $this->caja->id);

    foreach ([$this->admin, $this->encargado] as $usuario) {
        $this->actingAs($usuario);
        $this->get(route('caja', ['vista' => 'mi-caja', 'caja' => $this->caja->id]))->assertOk()
            ->assertSee('Lo que debe haber en tu cajón')->assertSee('Mis cobros de este turno')
            ->assertSee('Caja Central')->assertSee('Bs 120,00')
            ->assertDontSee('Cajas en este momento');
        $this->get(route('caja'))->assertOk()->assertSee('Cajas en este momento');
    }

    // «Cobrado por mí» es de quien mira, no de toda la caja.
    Livewire::actingAs($this->admin)->withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $this->caja->id])->test(Arqueo::class)
        ->assertViewHas('mios', fn ($m) => $m['ingresos'] === '20.00');
    Livewire::actingAs($this->encargado)->withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $this->caja->id])->test(Arqueo::class)
        ->assertViewHas('mios', fn ($m) => $m['ingresos'] === '0.00');
});

test('cerrar desde Mi caja cierra la caja que se está viendo aunque la barra muestre otra', function () {
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->caja, '10.00');
    $deSur = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sur->cajaPrincipal(), '55.00');

    Livewire::withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $deSur->caja_id])->test(Arqueo::class)
        ->assertSee('Bs 55,00')
        ->call('cerrarMiCaja')
        ->assertDispatched('abrir-cierre-caja', turnoId: $deSur->id);
});

test('Mi caja no muestra cajas fuera del alcance ni de otra empresa aunque se cambie el id', function () {
    app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sur->cajaPrincipal(), '555.00');
    [, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    $sucursalB = Sucursal::factory()->create(['empresa_id' => $adminB->empresa_id]);
    $turnoB = app(AbrirTurnoCaja::class)->ejecutar($adminB, $sucursalB->cajaPrincipal(), '888.00');

    // El encargado de la Central pide la caja de Sur; el administrador, la de otra empresa; la vendedora, cualquiera.
    foreach ([[$this->encargado, $this->sur->cajaPrincipal()->id], [$this->vendedora, $this->sur->cajaPrincipal()->id], [$this->encargado, $turnoB->caja_id]] as [$usuario, $cajaId]) {
        Livewire::actingAs($usuario)->withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $cajaId, 'sucursal' => (string) $this->sur->id])->test(Arqueo::class)
            ->assertViewHas('miCaja', fn ($caja) => $caja->id === $this->caja->id)
            ->assertDontSee('555,00')->assertDontSee('888,00');
    }

    Livewire::actingAs($this->admin)->withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $turnoB->caja_id])->test(Arqueo::class)
        ->assertViewHas('miCaja', fn ($caja) => $caja->empresa_id === $this->empresa->id)
        ->assertDontSee('888,00');
});

test('el administrador y el encargado modifican el fondo inicial y queda registrado quién lo cambió', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 09:00', 'America/La_Paz'));
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->vendedora, $this->caja, '100.00');
    venderVeinte($this->vendedora, $this->central, $this->caja->id);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:30', 'America/La_Paz'));

    // Encargado, desde el popup de la barra.
    Livewire::actingAs($this->encargado)->test(ControlCajaTopbar::class)
        ->call('verTurno')
        ->assertSeeHtml('data-test="editar-fondo"')
        ->call('editarFondo')
        ->assertSet('fondoNuevo', '100.00')
        ->set('fondoNuevo', '150,55')
        ->call('guardarFondo')
        ->assertHasNoErrors()
        ->assertSet('editandoFondo', false)
        ->assertDispatched('turno-modificado')
        ->assertSee('Eva Paz cambió el fondo inicial de Bs 100,00 a Bs 150,55 el 23/12/2026 10:30.')
        ->assertSee('Bs 170,55');           // esperado: 150,55 + 20 de la venta

    // Administrador, desde Mi caja.
    Livewire::actingAs($this->admin)->withQueryParams(['vista' => 'mi-caja', 'caja' => (string) $this->caja->id])->test(Arqueo::class)
        ->call('modificarFondo', $turno->id)
        ->assertSet('editandoFondo', true)
        ->set('fondoNuevo', '80')
        ->call('guardarFondo')
        ->assertHasNoErrors()
        ->assertSee($this->admin->name.' cambió el fondo inicial de Bs 150,55 a Bs 80,00');

    $turno->refresh();
    $cambios = Auditoria::query()->where('accion', CorregirFondoInicial::ACCION)->orderBy('id')->get();
    expect($turno->monto_apertura)->toBe('80.00')
        ->and($turno->usuario_apertura_id)->toBe($this->vendedora->id)
        ->and($turno->calcularArqueo()['efectivo_esperado'])->toBe('100.00')
        ->and($cambios->pluck('usuario_id')->all())->toBe([$this->encargado->id, $this->admin->id])
        ->and($cambios->pluck('entidad_id')->unique()->all())->toBe([$turno->id])
        ->and($cambios[0]->antes)->toBe(['monto_apertura' => '100.00'])
        ->and($cambios[0]->despues)->toBe(['monto_apertura' => '150.55'])
        // El fondo no es un ingreso: no crea movimientos de caja.
        ->and(MovimientoCaja::query()->where('turno_caja_id', $turno->id)->count())->toBe(1);

    // La vendedora ve quién lo cambió, sin el botón.
    Livewire::actingAs($this->vendedora)->test(ControlCajaTopbar::class)
        ->call('verTurno')
        ->assertSee('Eva Paz cambió el fondo inicial')
        ->assertDontSeeHtml('data-test="editar-fondo"');
});

test('el vendedor no modifica el fondo inicial aunque llame a los métodos o a la acción', function () {
    $turno = app(AbrirTurnoCaja::class)->ejecutar($this->vendedora, $this->caja, '100.00');

    Livewire::actingAs($this->vendedora)->test(ControlCajaTopbar::class)
        ->call('verTurno')
        ->call('editarFondo')
        ->assertSet('editandoFondo', false)
        ->set('fondoNuevo', '10')
        ->call('guardarFondo')
        ->assertHasErrors('fondoNuevo');

    expect(fn () => app(CorregirFondoInicial::class)->ejecutar($this->vendedora, $turno, '10'))
        ->toThrow(ValidationException::class, 'Solo el administrador o el encargado pueden modificar el fondo inicial.');
    expect($turno->refresh()->monto_apertura)->toBe('100.00')
        ->and(Auditoria::query()->where('accion', CorregirFondoInicial::ACCION)->exists())->toBeFalse();
});

test('no se modifica un turno cerrado, de otra sucursal ni de otra empresa, ni con importes inválidos', function () {
    $accion = app(CorregirFondoInicial::class);
    $deSur = app(AbrirTurnoCaja::class)->ejecutar($this->admin, $this->sur->cajaPrincipal(), '50.00');
    expect(fn () => $accion->ejecutar($this->encargado, $deSur, '10'))->toThrow(ValidationException::class);

    [, $adminB] = empresaConAdministrador();
    expect(fn () => $accion->ejecutar($adminB, $deSur, '10'))->toThrow(ModelNotFoundException::class);

    foreach (['-1', 'abc', '', '10.555'] as $invalido) {
        expect(fn () => $accion->ejecutar($this->admin, $deSur, $invalido))->toThrow(ValidationException::class);
    }

    // Guardar el mismo importe (doble clic) no agrega registros; 0 es válido.
    $accion->ejecutar($this->admin, $deSur, '0');
    $accion->ejecutar($this->admin, $deSur, '0.00');
    expect(Auditoria::query()->where('accion', CorregirFondoInicial::ACCION)->count())->toBe(1);

    app(CerrarTurnoCaja::class)->ejecutar($this->admin, $deSur, '0');
    expect(fn () => $accion->ejecutar($this->admin, $deSur, '30'))
        ->toThrow(ValidationException::class, 'Este turno ya está cerrado');
    expect($deSur->refresh()->monto_apertura)->toBe('0.00')
        ->and($deSur->diferencia)->toBe('0.00');
});
