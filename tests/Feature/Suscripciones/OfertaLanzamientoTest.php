<?php

use App\Domain\Suscripciones\PruebaGratis;
use App\Domain\Tenancy\Actions\RegistrarEmpresaPrueba;
use App\Enums\Rubro;
use App\Livewire\Admin\AjustesGlobales;
use App\Models\AjusteGlobal;
use App\Models\Auditoria;
use App\Models\Scopes\EmpresaScope;
use App\Models\Suscripcion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Oferta de lanzamiento (decisión del propietario, 14/12/2026): 6 meses gratis con cualquier plan
 * para 20 negocios. Los cupos que muestra el sitio los escribe a mano el superadmin y nada los
 * descuenta; con 0 la oferta termina y el registro vuelve a la prueba normal de 15 días.
 */

function cuposOferta(int $cupos): void
{
    $ajustes = AjusteGlobal::actual();
    $ajustes->oferta_cupos = $cupos;
    $ajustes->save();
}

function registrarConOferta(string $correo): User
{
    return app(RegistrarEmpresaPrueba::class)->ejecutar(
        ['nombre' => 'Tienda '.$correo, 'rubro' => Rubro::General, 'telefono' => '71234567'],
        ['name' => 'Ana Mamani', 'email' => $correo, 'password' => 'clave-segura-123'],
        'inventario',
    );
}

function pruebaHasta(User $usuario): string
{
    return Suscripcion::withoutGlobalScope(EmpresaScope::class)->where('empresa_id', $usuario->empresa_id)->sole()->prueba_hasta->format('Y-m-d');
}

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-08-31 10:00', 'America/La_Paz'));
});

test('with published spots a new company gets 6 months free; the spots never go down by themselves', function () {
    cuposOferta(8);

    $usuario = registrarConOferta('ana@ejemplo.com');

    // 31/08 + 6 meses cae en febrero: último día del mes, sin desbordar a marzo.
    expect(pruebaHasta($usuario))->toBe('2027-02-28')
        ->and(AjusteGlobal::actual()->oferta_cupos)->toBe(8)
        ->and(Auditoria::query()->where('accion', 'suscripcion.prueba_iniciada')->where('empresa_id', $usuario->empresa_id)->sole()->despues)
        ->toMatchArray(['prueba_hasta' => '2027-02-28', 'oferta_lanzamiento' => true]);
});

test('with zero spots the offer is over and registration goes back to the normal trial', function () {
    cuposOferta(0);

    $usuario = registrarConOferta('luis@ejemplo.com');

    expect(pruebaHasta($usuario))->toBe('2026-09-15');
});

test('a standalone installation never has the offer', function () {
    cuposOferta(5);
    config(['mozistock.deployment_mode' => 'standalone']);

    expect(PruebaGratis::ofertaActiva(AjusteGlobal::actual()))->toBeFalse()
        ->and(PruebaGratis::texto(AjusteGlobal::actual()))->toBe('15 días');
});

test('only the superadmin publishes the spots, from 0 to 20, and the change is audited', function () {
    $superadmin = User::factory()->superadmin()->create();

    Livewire::actingAs($superadmin)->test(AjustesGlobales::class)
        ->assertSet('oferta_cupos', '0')
        ->set('oferta_cupos', '21')->call('guardar')->assertHasErrors('oferta_cupos')
        ->set('oferta_cupos', '8')->call('guardar')->assertHasNoErrors();

    expect(AjusteGlobal::actual()->oferta_cupos)->toBe(8)
        ->and(Auditoria::query()->where('accion', 'mozistudios.ajustes_actualizados')->latest('id')->first()?->despues)->toMatchArray(['oferta_cupos' => 8])
        ->and(fn () => DB::table('ajustes_globales')->update(['oferta_cupos' => 21]))->toThrow(QueryException::class);

    [, $admin] = empresaConAdministrador();
    Livewire::actingAs($admin)->test(AjustesGlobales::class)->assertForbidden();
});

test('the website shows the offer with the exact published spots, and hides it at zero', function () {
    cuposOferta(8);

    $this->get('/')->assertOk()
        ->assertSee('Oferta de lanzamiento')
        ->assertSee('Quedan 8 cupos')
        ->assertSee('6 meses gratis para 20 negocios')
        ->assertSee('Probar gratis 6 meses')
        ->assertDontSee('Probar gratis 15 días');
    $this->get('/empieza')->assertOk()->assertSee('Quedan 8 cupos')->assertSee('Quiero mi cupo');
    $this->get('/precios')->assertOk()->assertSee('La prueba dura 6 meses con el plan que elijas');

    cuposOferta(1);
    $this->get('/')->assertOk()->assertSee('Queda 1 cupo');

    cuposOferta(0);
    $this->get('/')->assertOk()
        ->assertDontSee('Oferta de lanzamiento')
        ->assertDontSee('Quiero mi cupo')
        ->assertSee('Probar gratis 15 días');
});

test('the sign-up form promises the same trial it will give', function () {
    cuposOferta(8);
    $this->get(route('registro'))->assertOk()->assertSee('6 meses gratis');

    cuposOferta(0);
    $this->get(route('registro'))->assertOk()->assertSee('15 días gratis')->assertDontSee('6 meses gratis');
});

test('the terms explain the launch offer and the annual payment', function () {
    $this->get('/terminos')->assertOk()
        ->assertSee('3. Prueba gratis y ofertas de lanzamiento')
        ->assertSee('6 meses gratis, para una cantidad limitada de negocios')
        ->assertSee('Pago anual: al pagar 12 meses juntos')
        ->assertSee('Las sucursales y los usuarios extra se cobran a precio normal');
});
