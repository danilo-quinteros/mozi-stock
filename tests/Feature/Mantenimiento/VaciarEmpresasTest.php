<?php

use App\Domain\Mantenimiento\VaciarEmpresas;
use App\Models\AjusteGlobal;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Producción empieza de cero (decisión del propietario, 01/01/2027): mozistock:vaciar-empresas borra todas las empresas
 * y deja el superadministrador y la configuración general.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->superadmin = User::factory()->superadmin()->create(['email' => 'duenio@mozistock.test']);
    [$this->empresa, $this->admin] = empresaConAdministrador(['nombre' => 'Prospecto Uno']);
    [$this->otra] = empresaConAdministrador(['nombre' => 'Prospecto Dos']);
    $sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id]);
    User::factory()->vendedor($sucursal)->create();
    $this->actingAs($this->admin);
    cargarStock($this->admin, $sucursal, productoDe($this->empresa, ['nombre' => 'Café']), '5');
    $cliente = new Cliente(['nombre' => 'Persona de prueba']);
    $cliente->empresa_id = $this->empresa->id;
    $cliente->save();
    auth()->logout();

    Storage::disk('local')->put("empresas/{$this->empresa->id}/productos/foto.webp", 'x');
    Storage::disk('local')->put('certificados/empresa_1_a.p12', 'x');
    Storage::disk('local')->put('mozistudios/qr-pago.png', 'qr');
    Storage::disk('local')->put('sitio-web/portada.webp', 'og');
});

test('every table of the system is classified: a new one must say whether it is emptied', function () {
    $tablas = array_map(fn (object $t): string => $t->nombre, DB::select("SELECT TABLE_NAME AS nombre FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"));
    $clasificadas = [...VaciarEmpresas::VACIAR, ...VaciarEmpresas::CONSERVAR, ...VaciarEmpresas::SOLO_SUPERADMIN];

    expect(array_values(array_diff($tablas, $clasificadas)))->toBe([])
        ->and(array_values(array_diff($clasificadas, $tablas)))->toBe([])
        ->and(array_unique($clasificadas))->toHaveCount(count($clasificadas));

    // Todo lo que pertenece a una empresa se vacía.
    $conEmpresa = array_map(fn (object $t): string => $t->nombre, DB::select("SELECT TABLE_NAME AS nombre FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'empresa_id'"));
    expect(array_values(array_diff($conEmpresa, VaciarEmpresas::VACIAR, ['users'])))->toBe([]);
});

test('without --ejecutar, or with another database name, nothing is deleted', function () {
    $this->artisan('mozistock:vaciar-empresas')->expectsOutputToContain('Prospecto Uno')
        ->expectsOutputToContain('Vista previa: no se borró nada')->assertSuccessful();
    $this->artisan('mozistock:vaciar-empresas', ['--ejecutar' => true])
        ->expectsQuestion('Escribe el nombre de la base de datos para confirmar', 'otra_base')
        ->expectsOutputToContain('no se borró nada')->assertFailed();

    expect(DB::table('empresas')->count())->toBe(2)->and(DB::table('users')->count())->toBe(4);
    Storage::disk('local')->assertExists("empresas/{$this->empresa->id}/productos/foto.webp");
});

test('it deletes every company and keeps the superadmin and the general configuration', function () {
    DB::table('users')->insert(['name' => 'Registro a medias', 'email' => 'medias@prueba.test', 'password' => 'x', 'activo' => true]);
    $planes = DB::table('planes')->orderBy('id')->get()->all();
    $ajustes = AjusteGlobal::query()->count();
    $proveedores = DB::table('proveedores_externos')->count();
    $clave = $this->superadmin->getAuthPassword();

    $this->artisan('mozistock:vaciar-empresas', ['--ejecutar' => true])
        ->expectsQuestion('Escribe el nombre de la base de datos para confirmar', DB::connection()->getDatabaseName())
        ->expectsOutputToContain('Listo: 2 empresas y 4 usuarios borrados')->assertSuccessful();

    foreach (array_diff(VaciarEmpresas::VACIAR, ['auditoria']) as $tabla) {
        expect(DB::table($tabla)->count())->toBe(0, $tabla);
    }

    expect(DB::table('users')->pluck('email')->all())->toBe(['duenio@mozistock.test'])
        ->and($this->superadmin->fresh()->getAuthPassword())->toBe($clave)
        ->and(DB::table('planes')->orderBy('id')->get()->all())->toEqual($planes)
        ->and(AjusteGlobal::query()->count())->toBe($ajustes)
        ->and(DB::table('proveedores_externos')->count())->toBe($proveedores)
        ->and(Auditoria::query()->withoutGlobalScopes()->sole())->accion->toBe('sistema.empresas_vaciadas')
        // Las claves foráneas vuelven a exigirse.
        ->and((int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS v')->v)->toBe(1);

    Storage::disk('local')->assertMissing("empresas/{$this->empresa->id}/productos/foto.webp");
    Storage::disk('local')->assertMissing('certificados/empresa_1_a.p12');
    Storage::disk('local')->assertExists('mozistudios/qr-pago.png');
    Storage::disk('local')->assertExists('sitio-web/portada.webp');

    // El superadministrador entra y el alta de la primera empresa funciona.
    $this->actingAs($this->superadmin->fresh())->get(route('admin.empresas'))->assertOk()->assertDontSee('Prospecto Uno');
    [$nueva] = empresaConAdministrador(['nombre' => 'Cyclone '.Str::random(3)]);
    expect(DB::table('empresas')->count())->toBe(1)->and($nueva->exists)->toBeTrue();
});

test('without an active superadmin it refuses, so nobody is left outside', function () {
    $this->superadmin->forceFill(['activo' => false])->save();

    $this->artisan('mozistock:vaciar-empresas', ['--ejecutar' => true])->expectsOutputToContain('No hay un superadministrador activo')->assertFailed();
    expect(DB::table('empresas')->count())->toBe(2)
        ->and(fn () => app(VaciarEmpresas::class)->ejecutar())->toThrow(RuntimeException::class);
});
