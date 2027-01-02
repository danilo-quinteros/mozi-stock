<?php

use App\Domain\Catalogo\Actions\GuardarProducto;
use App\Domain\Identidad\Actions\GuardarRol;
use App\Domain\Inventario\Actions\RegistrarAjuste;
use App\Domain\Migracion\Pruebas\CopiarDesdePruebas;
use App\Domain\Migracion\Pruebas\OrigenPruebas;
use App\Domain\Produccion\Actions\GuardarMateriaPrima;
use App\Domain\Produccion\Actions\GuardarReceta;
use App\Domain\Tenancy\Actions\AprovisionarEmpresa;
use App\Domain\Tenancy\Actions\GuardarSucursal;
use App\Enums\Permiso;
use App\Enums\Rubro;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Copia a una empresa nueva de lo que configuró en el entorno de pruebas (decisión del propietario, 01/01/2027):
 * sucursales, usuarios, materias primas y recetas; sin compras, ventas, caja ni stock. El origen es otra empresa de la
 * misma base de pruebas automáticas: se lee, se le cambian los correos (son únicos en todo el sistema) y se copia.
 */

/** @return array{0: Empresa, 1: User} */
function cdpFabrica(string $nombre, string $correo): array
{
    return app(AprovisionarEmpresa::class)->ejecutar(null, ['nombre' => $nombre, 'rubro' => Rubro::Fabrica],
        ['name' => 'Admin '.$nombre, 'email' => $correo, 'password' => 'clave-del-admin-1'], true);
}

function cdpUnidad(Empresa $empresa, string $abreviatura): int
{
    return (int) DB::table('unidades_medida')->where('empresa_id', $empresa->id)->where('abreviatura', $abreviatura)->value('id');
}

/** @return array<string, mixed> */
function cdpLeer(Empresa $origen): array
{
    $datos = (new OrigenPruebas(DB::connection()))->leer($origen->id);
    DB::table('users')->where('empresa_id', $origen->id)->update(['email' => DB::raw("CONCAT('origen-', email)")]);

    return $datos;
}

function cdpProducto(Empresa $empresa, string $nombre): object
{
    return DB::table('productos')->where('empresa_id', $empresa->id)->where('nombre', $nombre)->sole();
}

beforeEach(function () {
    Storage::fake('local');
    [$this->origen, $this->adminOrigen] = cdpFabrica('Cyclone pruebas', 'jefe@cyclone.test');
    $this->actingAs($this->adminOrigen);

    $this->matriz = Sucursal::query()->sole();
    app(GuardarSucursal::class)->actualizar($this->adminOrigen, $this->matriz, ['nombre' => 'Central Mutualista', 'codigo' => 'CM', 'direccion' => 'Av. Mutualista', 'telefono' => '777']);
    $this->planta = app(GuardarSucursal::class)->crear($this->adminOrigen, ['nombre' => 'Fábrica', 'codigo' => 'FAB']);
    $this->caja2 = DB::table('cajas')->insertGetId(['empresa_id' => $this->origen->id, 'sucursal_id' => $this->planta->id, 'nombre' => 'Caja 2', 'modalidad' => 'individual', 'activa' => true, 'es_principal' => false]);

    $rol = app(GuardarRol::class)->crear($this->adminOrigen, ['nombre' => 'Jefe de planta', 'permisos' => ['produccion.gestionar']]);
    $this->jefe = User::factory()->conRol($rol, $this->planta)->create(['name' => 'Jefa de planta', 'email' => 'planta@cyclone.test', 'password' => 'clave-de-planta-1', 'caja_id' => $this->caja2]);
    $this->vendedor = darExtras(User::factory()->vendedor($this->matriz)->create(['email' => 'venta@cyclone.test']), Permiso::InventarioHistorial);
    User::factory()->vendedor($this->matriz)->inactivo()->create(['email' => 'inactivo@cyclone.test']);

    DB::table('unidades_medida')->where('id', cdpUnidad($this->origen, 'ml'))->update(['admite_decimales' => true]);
    $this->esencia = app(GuardarMateriaPrima::class)->crear($this->adminOrigen, ['nombre' => 'Esencia', 'unidad_medida_id' => cdpUnidad($this->origen, 'ml'), 'controla_vencimiento' => true]);
    $this->botella = app(GuardarMateriaPrima::class)->crear($this->adminOrigen, ['nombre' => 'Botella', 'unidad_medida_id' => cdpUnidad($this->origen, 'und.'), 'controla_vencimiento' => false]);
    $this->esencia->forceFill(['costo_promedio' => '0.012345'])->save();
    DB::table('stock_niveles')->insert(['empresa_id' => $this->origen->id, 'sucursal_id' => $this->planta->id, 'producto_id' => $this->esencia->id, 'cantidad' => '900', 'stock_minimo' => '50']);

    $this->granel = app(GuardarProducto::class)->crear($this->adminOrigen, ['nombre' => 'Jabón a granel', 'sku' => 'JAB-G', 'unidad_medida_id' => cdpUnidad($this->origen, 'L'),
        'tipo_venta' => 'medida', 'precio_consumidor' => '10', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => false]);
    $this->envasado = app(GuardarProducto::class)->crear($this->adminOrigen, ['nombre' => 'Jabón 1 L', 'sku' => 'JAB-1', 'unidad_medida_id' => cdpUnidad($this->origen, 'und.'),
        'tipo_venta' => 'unidad', 'precio_consumidor' => '15', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => false,
        'presentacion' => ['granel_id' => (string) $this->granel->id, 'granel_por_unidad' => '1', 'envases' => [['producto_id' => $this->botella->id, 'cantidad' => '1']]]]);
    $guardar = fn (string $esencia, ?int $version) => app(GuardarReceta::class)->ejecutar($this->adminOrigen, ['producto_id' => $this->granel->id, 'cantidad_base' => '100',
        'nota' => 'Mezclar', 'version' => $version, 'lineas' => [['producto_id' => $this->esencia->id, 'cantidad' => $esencia]]]);
    $guardar('9', null);
    $guardar('12.5', 1);

    DB::table('proveedores')->insert([
        ['empresa_id' => $this->origen->id, 'nombre' => 'Química Sur', 'telefono' => '700', 'activo' => true],
        ['empresa_id' => $this->origen->id, 'nombre' => 'Envases Viejos', 'telefono' => null, 'activo' => false],
    ]);

    auth()->logout();
    [$this->destino, $this->admin] = cdpFabrica('Cyclone', 'nuevo-admin@cyclone.test');
});

test('it copies branches, registers, roles, users, raw materials and recipes, without stock or operations', function () {
    $datos = cdpLeer($this->origen);
    app(CopiarDesdePruebas::class)->ejecutar($this->admin, $this->destino, $datos);
    $id = $this->destino->id;

    $sucursales = DB::table('sucursales')->where('empresa_id', $id)->orderBy('codigo')->get()->keyBy('codigo');
    expect($sucursales->keys()->all())->toBe(['CM', 'FAB'])
        ->and($sucursales['CM'])->nombre->toBe('Central Mutualista')->telefono->toBe('777')
        ->and(DB::table('cajas')->where('empresa_id', $id)->orderBy('id')->pluck('nombre')->all())->toBe(['Caja principal', 'Caja principal', 'Caja 2']);

    $jefa = User::query()->where('email', 'planta@cyclone.test')->sole();
    expect($jefa)->empresa_id->toBe($id)->sucursal_id->toBe((int) $sucursales['FAB']->id)
        ->and($jefa->rol->nombre)->toBe('Jefe de planta')->and((int) $jefa->rol->empresa_id)->toBe($id)
        ->and($jefa->tienePermiso(Permiso::ProduccionGestionar))->toBeTrue()
        ->and(DB::table('cajas')->where('id', $jefa->caja_id)->value('nombre'))->toBe('Caja 2')
        ->and(Hash::check('clave-de-planta-1', $jefa->getAuthPassword()))->toBeTrue()
        ->and($jefa->two_factor_secret)->toBeNull()
        ->and(User::query()->where('email', 'venta@cyclone.test')->sole()->tienePermiso(Permiso::InventarioHistorial))->toBeTrue()
        ->and(User::query()->where('email', 'jefe@cyclone.test')->sole()->esAdministrador())->toBeTrue()
        ->and(User::query()->where('empresa_id', $id)->where('email', 'inactivo@cyclone.test')->exists())->toBeFalse();

    $esencia = cdpProducto($this->destino, 'Esencia');
    $granel = cdpProducto($this->destino, 'Jabón a granel');
    $envasado = cdpProducto($this->destino, 'Jabón 1 L');
    $botella = cdpProducto($this->destino, 'Botella');
    expect($esencia)->clase->toBe('materia_prima')->sku->toBe($this->esencia->sku)->costo_promedio->toBe('0.012345')
        ->and((bool) $esencia->controla_vencimiento)->toBeTrue()
        ->and((int) $esencia->unidad_medida_id)->toBe(cdpUnidad($this->destino, 'ml'))
        ->and((bool) DB::table('unidades_medida')->where('id', $esencia->unidad_medida_id)->value('admite_decimales'))->toBeTrue()
        ->and((int) $envasado->granel_id)->toBe((int) $granel->id)
        ->and(DB::table('presentacion_envases')->where('empresa_id', $id)->sole())->producto_id->toBe($botella->id);

    expect(DB::table('proveedores')->where('empresa_id', $id)->orderBy('id')->get()->map(fn ($p) => [$p->nombre, $p->telefono, (bool) $p->activo])->all())
        ->toBe([['Química Sur', '700', true], ['Envases Viejos', null, false]]);

    // Solo la versión vigente, como versión 1 y con el ingrediente de esta empresa.
    $receta = DB::table('recetas')->where('empresa_id', $id)->sole();
    expect($receta)->producto_id->toBe($granel->id)->version->toBe(1)->cantidad_base->toBe('100.000')->nota->toBe('Mezclar')
        ->and(DB::table('receta_items')->where('empresa_id', $id)->sole())->producto_id->toBe($esencia->id)->cantidad->toBe('12.500');

    // El mínimo por sucursal sí; el stock y las operaciones no.
    expect(DB::table('stock_niveles')->where('empresa_id', $id)->sole())->cantidad->toBe('0.000')->stock_minimo->toBe('50.000')->sucursal_id->toBe($sucursales['FAB']->id);

    foreach (['movimientos_stock', 'operaciones_inventario', 'compras', 'ventas', 'movimientos_caja', 'lotes'] as $tabla) {
        expect(DB::table($tabla)->where('empresa_id', $id)->count())->toBe(0, $tabla);
    }

    // El origen no cambia.
    expect(DB::table('recetas')->where('empresa_id', $this->origen->id)->count())->toBe(2)
        ->and(DB::table('users')->where('empresa_id', $this->origen->id)->count())->toBe(4);
});

test('what the company already has is recognized, and a second run changes nothing', function () {
    $datos = cdpLeer($this->origen);
    DB::table('users')->where('id', $this->admin->id)->update(['email' => 'jefe@cyclone.test', 'name' => 'Alta en producción']);
    $this->actingAs($this->admin->fresh());
    $existente = app(GuardarProducto::class)->crear($this->admin, ['nombre' => 'Jabón a granel', 'sku' => 'JAB-G', 'unidad_medida_id' => cdpUnidad($this->destino, 'und.'),
        'tipo_venta' => 'unidad', 'precio_consumidor' => '99', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => false]);
    $ocupa = app(GuardarProducto::class)->crear($this->admin, ['nombre' => 'Otra cosa', 'sku' => 'JAB-1', 'unidad_medida_id' => cdpUnidad($this->destino, 'und.'),
        'tipo_venta' => 'unidad', 'precio_consumidor' => '1', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => false]);
    auth()->logout();
    DB::table('proveedores')->insert(['empresa_id' => $this->destino->id, 'nombre' => 'QUÍMICA SUR', 'activo' => true]);

    $copiar = app(CopiarDesdePruebas::class);
    expect($copiar->revisar($this->destino, $datos)['filas'])->toBe([
        ['Sucursales', 1, 1], ['Usuarios', 2, 1], ['Proveedores', 1, 1], ['Materias primas', 2, 0], ['Productos fabricados y presentaciones', 1, 1], ['Recetas', 1, 0],
    ]);
    $copiar->ejecutar($this->admin->fresh(), $this->destino, $datos);

    // El catálogo manda en el precio; la unidad es la de la receta. El código ocupado no se repite.
    expect(Producto::withoutGlobalScopes()->findOrFail($existente->id))->precio_consumidor->toBe('99.00')->unidad_medida_id->toBe(cdpUnidad($this->destino, 'L'))->tipo_venta->toBe('medida')
        ->and(DB::table('recetas')->where('empresa_id', $this->destino->id)->sole()->producto_id)->toBe($existente->id)
        ->and(cdpProducto($this->destino, 'Jabón 1 L')->sku)->toBeNull()
        ->and(cdpProducto($this->destino, 'Otra cosa')->id)->toBe($ocupa->id)
        ->and($this->admin->fresh()->name)->toBe('Alta en producción');

    $antes = [DB::table('users')->count(), DB::table('productos')->count(), DB::table('recetas')->count(), DB::table('sucursales')->count()];
    expect(fn () => $copiar->ejecutar($this->admin->fresh(), $this->destino, $datos))->toThrow(RuntimeException::class, 'ya recibió sus datos')
        ->and([DB::table('users')->count(), DB::table('productos')->count(), DB::table('recetas')->count(), DB::table('sucursales')->count()])->toBe($antes);
});

test('a product migrated from the old system that is renamed in pruebas is still the same, and its stock goes to a lot', function () {
    DB::table('productos')->whereIn('id', [$this->granel->id, $this->envasado->id])->update(['controla_vencimiento' => true]);
    DB::table('migracion_origenes')->insert(['empresa_id' => $this->origen->id, 'sistema' => 'cyclone', 'entidad' => 'producto', 'origen_id' => '20', 'destino_id' => $this->granel->id]);
    $datos = cdpLeer($this->origen);

    $this->actingAs($this->admin);
    $migrado = app(GuardarProducto::class)->crear($this->admin, ['nombre' => 'Jabon granel (viejo)', 'sku' => 'VIEJO', 'unidad_medida_id' => cdpUnidad($this->destino, 'L'),
        'tipo_venta' => 'medida', 'precio_consumidor' => '8', 'stock_minimo' => '0', 'controla_stock' => true, 'controla_vencimiento' => false]);
    $matriz = Sucursal::query()->sole();
    cargarStock($this->admin, $matriz, $migrado, '30');
    // En otra sucursal su saldo es negativo: sigue igual y queda como faltante «Sin lote».
    $norte = Sucursal::factory()->create(['empresa_id' => $this->destino->id, 'nombre' => 'Norte', 'codigo' => 'NOR']);
    DB::table('stock_niveles')->insert(['empresa_id' => $this->destino->id, 'sucursal_id' => $norte->id, 'producto_id' => $migrado->id, 'cantidad' => '-4']);
    DB::table('migracion_origenes')->insert(['empresa_id' => $this->destino->id, 'sistema' => 'cyclone', 'entidad' => 'producto', 'origen_id' => '20', 'destino_id' => $migrado->id]);
    auth()->logout();

    $copiar = app(CopiarDesdePruebas::class);
    expect(implode(' ', $copiar->revisar($this->destino, $datos)['avisos']))->toContain('«Jabon granel (viejo)» pasa a llamarse «Jabón a granel»')
        ->toContain('cuesta 8.00 aquí y 10.00 en pruebas: queda en 8.00');
    $copiar->ejecutar($this->admin, $this->destino, $datos);

    expect(cdpProducto($this->destino, 'Jabón a granel'))->id->toBe($migrado->id)->sku->toBe('JAB-G')->precio_consumidor->toBe('8.00')
        ->and(DB::table('recetas')->where('empresa_id', $this->destino->id)->sole()->producto_id)->toBe($migrado->id)
        ->and(stockDe($matriz, $migrado))->toBe('30.000')->and(stockDe($norte, $migrado))->toBe('-4.000')
        ->and((bool) DB::table('productos')->where('id', $migrado->id)->value('controla_vencimiento'))->toBeTrue();

    // En cada sucursal la suma de los lotes es el stock total, también bajo cero; el próximo ingreso cubre el faltante.
    $porLote = fn (Sucursal $s): string => (string) DB::table('stock_lotes')->where('producto_id', $migrado->id)->where('sucursal_id', $s->id)->sum('cantidad');
    expect($porLote($matriz))->toBe('30.000')->and($porLote($norte))->toBe('-4.000');
    $this->actingAs($this->admin);
    app(RegistrarAjuste::class)->ejecutar($this->admin, [
        'tipo' => 'entrada', 'motivo' => 'reposicion_manual', 'sucursal_id' => $norte->id, 'nota' => 'Reposición', 'clave' => (string) Str::uuid(),
        'lineas' => [['producto_id' => $migrado->id, 'cantidad' => '10', 'lote' => 'N1', 'vencimiento' => '09/2028']],
    ]);
    expect(stockDe($norte, $migrado))->toBe('6.000')->and($porLote($norte))->toBe('6.000')
        ->and(DB::table('stock_lotes')->where('producto_id', $migrado->id)->where('cantidad', '<', 0)->count())->toBe(0);
});

test('a branch the old system renamed after pruebas is matched by its name, not by its old id', function () {
    // En pruebas la 6 es la fábrica. Hoy, en el sistema anterior, la fábrica es la 3 y la 6 es «Ventas Empresariales».
    $origen = fn (int $empresa, string $viejo, int $sucursal): array => ['empresa_id' => $empresa, 'sistema' => 'cyclone', 'entidad' => 'sucursal', 'origen_id' => $viejo, 'destino_id' => $sucursal];
    DB::table('migracion_origenes')->insert($origen($this->origen->id, '6', $this->planta->id));
    $datos = cdpLeer($this->origen);

    $this->actingAs($this->admin);
    $central = app(GuardarSucursal::class)->crear($this->admin, ['nombre' => 'Central Mutualista', 'codigo' => 'S9']);
    $fabrica = app(GuardarSucursal::class)->crear($this->admin, ['nombre' => 'Fábrica', 'codigo' => 'S3']);
    $ventas = app(GuardarSucursal::class)->crear($this->admin, ['nombre' => 'Ventas Empresariales', 'codigo' => 'S6']);
    DB::table('migracion_origenes')->insert([$origen($this->destino->id, '3', $fabrica->id), $origen($this->destino->id, '6', $ventas->id)]);
    auth()->logout();

    app(CopiarDesdePruebas::class)->ejecutar($this->admin, $this->destino, $datos);

    expect(DB::table('sucursales')->where('empresa_id', $this->destino->id)->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Casa Matriz', 'Central Mutualista', 'Fábrica', 'Ventas Empresariales'])
        ->and(DB::table('users')->where('empresa_id', $this->destino->id)->where('email', 'planta@cyclone.test')->value('sucursal_id'))->toBe($fabrica->id)
        ->and(DB::table('users')->where('empresa_id', $this->destino->id)->where('email', 'venta@cyclone.test')->value('sucursal_id'))->toBe($central->id)
        ->and(DB::table('stock_niveles')->where('empresa_id', $this->destino->id)->where('stock_minimo', '50')->value('sucursal_id'))->toBe($fabrica->id);
});

test('the plan limit, Producción off or another company stop the copy without writing anything', function () {
    $datos = cdpLeer($this->origen);
    $copiar = app(CopiarDesdePruebas::class);
    [$tercera, $adminTercera] = cdpFabrica('Otra', 'otra@empresa.test');
    expect(fn () => $copiar->ejecutar($adminTercera, $this->destino, $datos))->toThrow(RuntimeException::class, 'administrador activo de la misma empresa');

    $plan = Plan::query()->orderBy('id')->firstOrFail();
    $plan->forceFill(['sucursales_incluidas' => 1, 'usuarios_incluidos' => 2])->save();
    DB::table('suscripciones')->insert(['empresa_id' => $this->destino->id, 'plan_id' => $plan->id, 'precio_mensual' => '150', 'dia_vencimiento' => 1, 'vencimiento' => '2027-02-01']);
    DB::table('empresa_capacidades')->where('empresa_id', $this->destino->id)->where('capacidad', 'produccion')->update(['activa' => false]);

    $problemas = implode(' ', $copiar->revisar($this->destino, $datos)['problemas']);
    expect($problemas)->toContain('2 sucursales y su plan permite 1')->toContain('4 usuarios y su plan permite 2')->toContain('Activa la función «Producción»')
        ->and(fn () => $copiar->ejecutar($this->admin, $this->destino, $datos))->toThrow(RuntimeException::class)
        ->and(DB::table('sucursales')->where('empresa_id', $this->destino->id)->count())->toBe(1)
        ->and(DB::table('productos')->whereIn('empresa_id', [$this->destino->id, $tercera->id])->count())->toBe(0);
});

test('the command lists the companies of the other database, previews and never copies the e-mail of another account', function () {
    $base = DB::connection()->getDatabaseName();
    config(['database.connections.'.OrigenPruebas::CONEXION => config('database.connections.mysql')]);

    $this->artisan('mozistock:copiar-de-pruebas', ['empresa' => $this->destino->id])->expectsOutputToContain('--origen=')->assertFailed();
    $this->artisan('mozistock:copiar-de-pruebas', ['empresa' => $this->destino->id, '--origen' => $base, '--empresa-origen' => $this->destino->id])
        ->expectsOutputToContain('son la misma empresa')->assertFailed();
    $this->artisan('mozistock:copiar-de-pruebas', ['empresa' => 999999, '--origen' => $base])->expectsOutputToContain('No existe esa empresa')->assertFailed();

    $datos = (new OrigenPruebas(DB::connection()))->leer($this->origen->id);
    $avisos = implode(' ', app(CopiarDesdePruebas::class)->revisar($this->destino, $datos)['avisos']);
    expect($avisos)->toContain('planta@cyclone.test ya lo usa otra cuenta')->toContain('Migrar desde Cyclone')->toContain('1 usuarios')
        ->and((new OrigenPruebas(DB::connection()))->leer(999999))->toBeNull()
        ->and(collect((new OrigenPruebas(DB::connection()))->empresas())->firstWhere('id', $this->origen->id))
        ->toBe(['id' => $this->origen->id, 'nombre' => 'Cyclone pruebas', 'usuarios' => 3, 'materias' => 2, 'recetas' => 1]);
});
