<?php

use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\ManualDemoSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Los datos de demostración del manual se crean con las acciones reales del sistema. Si una acción cambia su contrato,
 * esta prueba avisa antes de que el script de capturas falle a mitad de camino.
 */

test('los datos de demostración del manual se generan con las acciones del sistema', function () {
    $seeder = app(ManualDemoSeeder::class);
    $seeder->clave = 'ClaveDeDemo2026xyz';
    $seeder->run();

    expect(Empresa::query()->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Minimarket Los Andes', 'Laboratorio Limpio', 'Moda Urbana', 'Distribuidora del Valle', 'Café La Esquina', 'Ferretería El Tornillo', 'Distribuidora Brillo Sur', 'Taller Mecánico El Pistón']);

    foreach (ManualDemoSeeder::CORREOS as $correo) {
        expect(User::query()->where('email', $correo)->exists())->toBeTrue("Falta el usuario {$correo}");
    }

    $cyclone = Empresa::query()->where('nombre', 'Distribuidora Brillo Sur')->sole();
    expect(DB::table('empresa_proveedor_externo')->where('empresa_id', $cyclone->id)->where('activo', true)->exists())->toBeTrue()
        ->and(DB::table('catalogo_externo_productos')->where('disponible', true)->count())->toBe(15)
        ->and(DB::table('proveedores')->where('empresa_id', $cyclone->id)->where('nombre', 'Cyclone')->exists())->toBeTrue()
        ->and(DB::table('productos')->where('empresa_id', $cyclone->id)->count())->toBe(0);

    // Taller: rubro Servicios, con tres servicios sin stock (tema y video de Servicios).
    $taller = Empresa::query()->where('nombre', 'Taller Mecánico El Pistón')->sole();
    expect(DB::table('empresa_capacidades')->where('empresa_id', $taller->id)->where('capacidad', 'servicios')->where('activa', true)->exists())->toBeTrue()
        ->and(DB::table('productos')->where('empresa_id', $taller->id)->where('es_servicio', true)->where('controla_stock', false)->count())->toBe(3)
        ->and(DB::table('productos')->where('empresa_id', $taller->id)->where('es_servicio', false)->count())->toBe(0);

    $tienda = Empresa::query()->where('nombre', 'Minimarket Los Andes')->sole();
    $carlos = DB::table('clientes')->where('empresa_id', $tienda->id)->where('nombre', 'Carlos Mendoza')->value('id');
    $credito = DB::table('ventas')->where('cliente_id', $carlos)->sole();

    // El ejemplo del manual: Bs 200 a crédito cobrados 50 / 30 / 120 en tres días distintos, nunca 200 el primer día.
    // La cuota inicial queda en pagos_venta; los abonos posteriores, en cobros (uno por día).
    $cobros = DB::table('pagos_venta')->where('venta_id', $credito->id)->get(['monto', 'fecha_cobro'])
        ->concat(DB::table('cobros')->join('cobro_aplicaciones', 'cobro_aplicaciones.cobro_id', '=', 'cobros.id')
            ->where('cobro_aplicaciones.venta_id', $credito->id)->get(['cobros.monto', 'cobros.fecha_cobro']))
        ->sortBy('fecha_cobro')->values();
    expect($credito->total)->toBe('200.00')
        ->and($credito->saldo_pendiente)->toBe('0.00')
        ->and($cobros->pluck('monto')->all())->toBe(['50.00', '30.00', '120.00'])
        ->and($cobros->pluck('fecha_cobro')->map(fn ($f) => substr((string) $f, 0, 10))->unique())->toHaveCount(3);

    expect(DB::table('ventas')->where('empresa_id', $tienda->id)->count())->toBeGreaterThan(40)
        ->and(DB::table('turnos_caja')->where('empresa_id', $tienda->id)->where('estado', 'abierto')->count())->toBe(2)
        ->and(DB::table('pedidos')->where('empresa_id', $tienda->id)->where('estado', 'pendiente')->count())->toBe(2);
});
