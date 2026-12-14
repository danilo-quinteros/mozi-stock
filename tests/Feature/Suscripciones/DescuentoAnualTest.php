<?php

use App\Domain\SitioWeb\PlanesSitio;
use App\Domain\Suscripciones\Actions\ConfigurarSuscripcion;
use App\Domain\Suscripciones\Actions\EnviarComprobantePago;
use App\Domain\Suscripciones\Actions\RevisarComprobantePago;
use App\Domain\Suscripciones\DescuentoAnual;
use App\Livewire\Admin\AjustesGlobales;
use App\Livewire\Empresa\MiSuscripcion;
use App\Models\AjusteGlobal;
use App\Models\Empresa;
use App\Models\PagoSaas;
use App\Models\Plan;
use App\Models\Scopes\EmpresaScope;
use App\Models\Suscripcion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Descuento por pago anual (decisión del propietario, 14/12/2026): el superadmin fija un porcentaje
 * en Configuración global; al pagar 12 meses se descuenta del precio del plan (los extras van a
 * precio normal) y el sitio web publica ese mismo precio, con el selector en Anual por defecto.
 */

function descuentoAnual(int $porcentaje): void
{
    $ajustes = AjusteGlobal::actual();
    $ajustes->descuento_anual = $porcentaje;
    $ajustes->save();
}

function planAnual(Empresa $empresa, string $precio = '150.00'): Suscripcion
{
    $plan = Plan::factory()->create([
        'codigo' => 'plan-'.Str::lower(Str::random(10)),
        'precio_mensual' => $precio,
        'sucursales_incluidas' => 1,
        'usuarios_incluidos' => 3,
        'precio_sucursal_extra' => '120.00',
        'precio_paquete_usuarios' => '50.00',
        'usuarios_por_paquete' => 5,
    ]);

    return app(ConfigurarSuscripcion::class)->ejecutar(User::factory()->superadmin()->create(), $empresa, $precio, '2026-12-20', null, $plan->id);
}

function comprobanteAnual(User $admin, int $meses): PagoSaas
{
    return app(EnviarComprobantePago::class)->ejecutar($admin,
        ['meses' => $meses, 'nota' => null, 'clave' => (string) Str::uuid()], imagenPng('comprobante.png'));
}

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'America/La_Paz'));
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->superadmin = User::factory()->superadmin()->create();
});

test('the discount is computed in decimal on the plan only, rounded once to cents', function () {
    expect(DescuentoAnual::importe('150.00', 12, 30))->toBe('540.00')
        ->and(DescuentoAnual::importe('150.00', 6, 30))->toBe('0.00')
        ->and(DescuentoAnual::importe('150.00', 12, 0))->toBe('0.00')
        // 149,99 × 12 × 15 % = 269,982 → 269,98; 99,99 × 12 × 5 % = 59,994 → 59,99; 0,05 × 12 × 25 % = 0,15
        ->and(DescuentoAnual::importe('149.99', 12, 15))->toBe('269.98')
        ->and(DescuentoAnual::importe('99.99', 12, 5))->toBe('59.99')
        ->and(DescuentoAnual::importe('0.05', 12, 25))->toBe('0.15')
        ->and(DescuentoAnual::porcentaje(91))->toBe(0)
        ->and(DescuentoAnual::porcentaje('30'))->toBe(30)
        ->and(DescuentoAnual::plan('150.00', 30))->toBe(['anual' => '1260.00', 'mensual' => '105.00'])
        ->and(DescuentoAnual::plan('149.99', 15))->toBe(['anual' => '1529.90', 'mensual' => '127.49'])
        ->and(DescuentoAnual::renovacion(['plan' => '150.00', 'total' => '270.00'], 12, 30))
        ->toBe(['subtotal' => '3240.00', 'porcentaje' => 30, 'descuento' => '540.00', 'importe' => '2700.00']);
});

test('paying 12 months charges the plan with the discount and extras at full price; other periods are unchanged', function () {
    descuentoAnual(30);
    planAnual($this->empresa);
    Suscripcion::withoutGlobalScope(EmpresaScope::class)->where('empresa_id', $this->empresa->id)->update(['sucursales_extra' => 1]);
    $this->actingAs($this->admin);

    $seis = comprobanteAnual($this->admin, 6);
    expect($seis->importe)->toBe('1620.00')->and($seis->descuento_porcentaje)->toBe(0)->and($seis->descuento_importe)->toBe('0.00');
    app(RevisarComprobantePago::class)->rechazar($this->superadmin, $seis->id, 'Prueba');

    // (150 + 120) × 12 = 3.240 − 30 % de 150 × 12 (540) = 2.700
    $anual = comprobanteAnual($this->admin, 12);
    expect($anual->importe)->toBe('2700.00')
        ->and($anual->precio_mensual)->toBe('270.00')
        ->and($anual->descuento_porcentaje)->toBe(30)
        ->and($anual->descuento_importe)->toBe('540.00');

    $aprobado = app(RevisarComprobantePago::class)->aprobar($this->superadmin, $anual->id, true);
    expect($aprobado->vencimiento_nuevo?->format('Y-m-d'))->toBe('2027-12-20');
});

test('the discount is frozen on the receipt when it is sent', function () {
    descuentoAnual(20);
    planAnual($this->empresa);
    $this->actingAs($this->admin);

    $pago = comprobanteAnual($this->admin, 12);
    descuentoAnual(40);

    expect($pago->fresh()->importe)->toBe('1440.00')->and($pago->fresh()->descuento_porcentaje)->toBe(20);
});

test('the database rejects a receipt whose discount does not match the plan, months or amount', function () {
    descuentoAnual(30);
    planAnual($this->empresa);
    $this->actingAs($this->admin);
    $pago = comprobanteAnual($this->admin, 12);

    foreach ([
        ['descuento_importe' => '500.00', 'importe' => '1300.00'],
        ['meses' => 6, 'importe' => '360.00'],
        ['descuento_porcentaje' => 95, 'descuento_importe' => '1710.00', 'importe' => '90.00'],
        ['importe' => '1800.00'],
    ] as $cambio) {
        expect(fn () => DB::table('pagos_saas')->where('id', $pago->id)->update($cambio))->toThrow(QueryException::class);
    }

    expect(fn () => DB::table('ajustes_globales')->update(['descuento_anual' => 91]))->toThrow(QueryException::class);
});

test('Mi suscripción shows the discounted amount for 12 months', function () {
    descuentoAnual(30);
    planAnual($this->empresa);

    Livewire::actingAs($this->admin)->test(MiSuscripcion::class)
        ->call('abrir')
        ->assertSee('12 meses · Bs 1.260,00')->assertSee('(ahorras 30% del plan)')
        ->set('meses', 12)
        ->assertSeeHtml('data-test="importe-renovacion">Bs 1.260,00')
        ->assertSee('12 meses Bs 1.800,00 − descuento anual 30% del plan Bs 540,00')
        ->set('meses', 3)
        ->assertSeeHtml('data-test="importe-renovacion">Bs 450,00');
});

test('only the superadmin sets the annual discount, between 0 and 90 percent, and it is audited', function () {
    Livewire::actingAs($this->superadmin)->test(AjustesGlobales::class)
        ->assertSet('descuento_anual', '0')
        ->set('descuento_anual', '91')->call('guardar')->assertHasErrors('descuento_anual')
        ->set('descuento_anual', '30')->call('guardar')->assertHasNoErrors();

    expect(AjusteGlobal::actual()->descuento_anual)->toBe(30);
    $this->assertDatabaseHas('auditoria', ['accion' => 'mozistudios.ajustes_actualizados']);

    Livewire::actingAs($this->admin)->test(AjustesGlobales::class)->assertForbidden();
});

test('the website shows annual prices by default with the configurable label, and monthly as the alternative', function () {
    Plan::query()->update(['activo' => false]);
    Plan::factory()->create(['codigo' => 'web-anual', 'titulo' => 'Inventario', 'precio_mensual' => '150.00', 'activo' => true, 'orden' => 1, 'siat_habilitado' => false, 'agente_ia' => false]);

    $this->get('/precios')->assertOk()->assertDontSee('periodo-pago')->assertSee('Planes mensuales en bolivianos');

    descuentoAnual(30);
    $respuesta = $this->get('/precios')->assertOk();
    $html = $respuesta->getContent();

    $respuesta->assertSee('30% de descuento')
        ->assertSee('Planes en bolivianos, mensuales o anuales con 30% de descuento')
        ->assertSee('12 meses juntos con 30% de descuento en el precio del plan');
    expect($html)->toMatch('/value="anual" checked/')
        ->not->toMatch('/value="mensual" checked/')
        ->toContain('<b>105</b>')
        ->toContain('Bs 1.260,00</b> al año')
        ->toContain('<b>150</b>');

    $plan = PlanesSitio::activos(30)->firstWhere('codigo', 'web-anual');
    expect($plan['anual'])->toBe('1260.00')->and($plan['mes_anual'])->toBe('105.00');

    $this->get('/empieza')->assertOk()->assertSee('30% de descuento');
});
