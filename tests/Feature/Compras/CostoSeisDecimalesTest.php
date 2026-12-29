<?php

use App\Domain\AgenteMozi\Datos\ConsultaDatos;
use App\Domain\Compras\Actions\RegistrarCompra;
use App\Domain\Compras\CalculadoraCompra;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Tenancy\Actions\CambiarFuncionesEmpresa;
use App\Enums\Capacidad;
use App\Enums\Rubro;
use App\Livewire\Compras\NuevaCompra;
use App\Models\Compra;
use App\Models\CompraItem;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Costo unitario de compras con hasta 6 decimales (decisión del propietario, 29/12/2026): una materia prima medida en
 * ml cuesta menos de un céntimo. Los importes (subtotal, total, caja, deuda) siguen en céntimos.
 */

/** @param array<int|string, array<string, mixed>> $lineas */
function csdComprar(User $admin, Sucursal $sucursal, array $lineas, array $extra = []): Compra
{
    return app(RegistrarCompra::class)->ejecutar($admin, $extra + [
        'sucursal_id' => $sucursal->id, 'proveedor_id' => Proveedor::query()->orderBy('id')->value('id'), 'referencia' => null, 'lineas' => $lineas,
        'metodo' => 'efectivo', 'efectivo' => null, 'electronico' => null, 'externo' => true, 'clave' => (string) Str::uuid(),
    ]);
}

function csdMateria(User $admin, UnidadMedida $unidad, string $nombre): Producto
{
    return app(GuardarMateriaPrima::class)->crear($admin, [
        'nombre' => $nombre, 'unidad_medida_id' => $unidad->id, 'usos' => '', 'stock_minimo' => '', 'stock_maximo' => '', 'controla_vencimiento' => false,
    ]);
}

function csdCosto(Producto $producto): string
{
    return (string) DB::table('productos')->where('id', $producto->id)->value('costo_promedio');
}

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    app(CambiarFuncionesEmpresa::class)->ejecutar($this->admin, $this->empresa, Rubro::General, [Capacidad::Produccion]);
    $this->sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->ml = new UnidadMedida(['nombre' => 'Mililitro', 'abreviatura' => 'ml', 'admite_decimales' => true, 'unidad_medida_sin' => 57]);
    $this->ml->empresa_id = $this->empresa->id;
    $this->ml->save();
    $proveedor = new Proveedor(['nombre' => 'Químicos del Oriente']);
    $proveedor->empresa_id = $this->empresa->id;
    $proveedor->save();
    $this->proveedor = $proveedor;
    $this->alcohol = csdMateria($this->admin, $this->ml, 'Alcohol');
    $this->actingAs($this->admin);
});

test('25.000 ml at Bs 0,0018 are bought for exactly Bs 45,00 and the average cost keeps every decimal', function () {
    $compra = csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '25000', 'costo' => '0,0018']]);

    expect($compra)->total->toBe('45.00')->pagado->toBe('45.00')->monto_efectivo->toBe('45.00')
        ->and($compra->items()->sole())->costo_unitario->toBe('0.001800')->subtotal->toBe('45.00')
        ->and(csdCosto($this->alcohol))->toBe('0.001800')
        ->and(stockDe($this->sucursal, $this->alcohol))->toBe('25000.000')
        ->and(DB::table('movimientos_caja')->where('empresa_id', $this->empresa->id)->pluck('monto')->map(fn ($m) => (string) $m)->all())->toBe(['45.00']);

    // Segunda compra: promedio ponderado exacto, (25.000 × 0,0018 + 40,00) / 47.000.
    csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '22000', 'costo' => '0.001818']]);
    expect(Compra::query()->latest('id')->firstOrFail()->total)->toBe('40.00')
        ->and(csdCosto($this->alcohol))->toBe('0.001809');
});

test('the balance owed to the supplier stays in cents', function () {
    $compra = csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '22000', 'costo' => '0.001818']], [
        'condicion' => 'parcial', 'pagado' => '10.50', 'vencimiento' => now()->addMonth()->format('Y-m-d'),
    ]);

    expect($compra)->total->toBe('40.00')->pagado->toBe('10.50')
        ->and((string) DB::table('cuentas_pagar')->where('compra_id', $compra->id)->value('saldo_pendiente'))->toBe('29.50');
});

test('line amounts round to the cent using every decimal of quantity × cost', function (string $cantidad, string $costo, string $subtotal) {
    expect(CalculadoraCompra::subtotal($cantidad, $costo))->toBe($subtotal);
})->with([
    'caso del cliente' => ['25000', '0.0018', '45.00'],
    'costo redondeado a mano' => ['22000', '0.0018', '39.60'],
    'costo completo' => ['22000', '0.001818', '40.00'],
    'medio céntimo exacto sube' => ['2.5', '0.002', '0.01'],
    'justo por debajo no sube' => ['2.499', '0.002', '0.00'],
    'cantidad y costo con todos sus decimales' => ['1234.567', '0.123456', '152.41'],
    'dos decimales, como siempre' => ['3.333', '10.05', '33.50'],
]);

test('more than 6 decimals, negatives and text are rejected and nothing is saved', function (string $costo) {
    expect(fn () => csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '1000', 'costo' => $costo]]))
        ->toThrow(ValidationException::class, 'Alcohol: el costo unitario debe ser un importe válido (hasta 6 decimales).');
    expect(Compra::query()->count())->toBe(0)->and(csdCosto($this->alcohol))->toBe('0.000000');
})->with(['0.0018181', '-0.0018', 'abc', '']);

test('a line with a cost that adds up to Bs 0,00 is rejected, a free line is not', function () {
    $agua = csdMateria($this->admin, $this->ml, 'Agua');
    $lineas = [$this->alcohol->id => ['cantidad' => '2', 'costo' => '0.0018'], $agua->id => ['cantidad' => '1000', 'costo' => '0.05']];

    // Aunque el total de la compra sea mayor que cero.
    expect(fn () => csdComprar($this->admin, $this->sucursal, $lineas))
        ->toThrow(ValidationException::class, 'Alcohol: 2 ml a Bs 0,0018 suma Bs 0,00. Revisa la cantidad y el costo.');
    expect(Compra::query()->count())->toBe(0)->and(stockDe($this->sucursal, $agua))->toBe('0.000');

    $lineas[$this->alcohol->id]['costo'] = '0';
    expect(csdComprar($this->admin, $this->sucursal, $lineas)->total)->toBe('50.00');
});

test('two lines of the same product only match when the cost is the same to the sixth decimal', function () {
    $linea = fn (string $costo): array => ['producto_id' => $this->alcohol->id, 'cantidad' => '1000', 'costo' => $costo];

    expect(fn () => csdComprar($this->admin, $this->sucursal, [$linea('0.0018'), $linea('0.0019')]))
        ->toThrow(ValidationException::class, 'aparece en varias líneas con costos distintos');
    expect(csdComprar($this->admin, $this->sucursal, [$linea('0.0018'), $linea('0,001800')])->total)->toBe('3.60');
});

test('the screen accepts the cost, shows it complete everywhere and proposes it in the next purchase', function () {
    $arroz = productoDe($this->empresa, ['nombre' => 'Arroz 5kg']);
    $pantalla = Livewire::test(NuevaCompra::class)
        ->set('sucursal_id', (string) $this->sucursal->id)
        ->set('proveedor_id', (string) $this->proveedor->id)
        ->call('agregarProducto', $this->alcohol->id)
        ->call('agregarProducto', $arroz->id)
        ->set('lineas.0.cantidad', '2')->set('lineas.0.costo', '0,0018')->set('lineas.1.costo', '28,50')
        ->assertSee('Suma Bs 0,00')
        ->set('lineas.0.cantidad', '25000')
        ->assertDontSee('Suma Bs 0,00')
        ->assertSee('Bs 45,00')
        ->call('revisar')->assertSet('confirmando', true)
        ->assertSee('Bs 0,0018')->assertSee('Bs 28,50')->assertDontSee('28,500')->assertSee('Bs 73,50')
        ->call('confirmar')->assertHasNoErrors();

    $compra = Compra::query()->sole();
    expect($compra->total)->toBe('73.50');

    foreach (['compras.ver', 'compras.imprimir'] as $ruta) {
        $this->get(route($ruta, $compra))->assertOk()->assertSee('Bs 0,0018')->assertSee('Bs 28,50')->assertDontSee('28,500');
    }

    Livewire::test(NuevaCompra::class)
        ->set('sucursal_id', (string) $this->sucursal->id)
        ->call('agregarProducto', $this->alcohol->id)
        ->call('agregarProducto', $arroz->id)
        ->assertSet('lineas.0.costo', '0.0018')
        ->assertSet('lineas.1.costo', '28.50');
});

test('Agente Mozi reads the complete unit cost and keeps amounts in cents', function () {
    csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '25000', 'costo' => '0.0018']]);

    expect(ConsultaDatos::valor('0.001800', 'money', Decimal::ESCALA_COSTO))->toBe('0.0018')
        ->and(ConsultaDatos::valor('28.500000', 'money', Decimal::ESCALA_COSTO))->toBe('28.50')
        ->and(ConsultaDatos::valor('45.005000', 'money'))->toBe('45.01');
});

test('going back to 2 decimals is refused while a small cost exists', function () {
    csdComprar($this->admin, $this->sucursal, [$this->alcohol->id => ['cantidad' => '25000', 'costo' => '0.0018']]);
    $migracion = require database_path('migrations/2026_12_29_120000_ampliar_costo_unitario_de_compras.php');

    expect(fn () => $migracion->down())->toThrow(RuntimeException::class, 'volver atrás los perdería')
        ->and((string) CompraItem::query()->sole()->costo_unitario)->toBe('0.001800');
});
