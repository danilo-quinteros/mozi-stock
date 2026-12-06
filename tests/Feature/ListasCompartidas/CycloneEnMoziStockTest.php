<?php

use App\Domain\CatalogoExterno\Actions\DescargarCatalogoCentral;
use App\Domain\CatalogoExterno\Actions\SincronizarEmpresa;
use App\Domain\CatalogoExterno\Actions\VincularEmpresaProveedor;
use App\Domain\CatalogoExterno\DTOs\ProductoExternoDto;
use App\Domain\CatalogoExterno\Fuentes\MoziStockFuente;
use App\Domain\ListasCompartidas\Actions\MarcarEmpresaProveedora;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Livewire\Admin\Empresas;
use App\Livewire\Admin\MarcarEmpresaProveedora as VentanaMarcar;
use App\Models\Auditoria;
use App\Models\CatalogoExternoProducto;
use App\Models\Categoria;
use App\Models\EmpresaProveedorExterno;
use App\Models\Producto;
use App\Models\ProductoVinculoExterno;
use App\Models\ProveedorExterno;
use App\Models\ProveedorExternoEmpresa;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** PNG de 1×1 válido, para las fotos. */
const LC_PNG_CYCLONE = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();

    $this->superadmin = User::factory()->superadmin()->create();
    [$this->cyclone, $this->adminCyclone] = empresaConAdministrador(['nombre' => 'Cyclone SRL']);
    [$this->distribuidora, $this->adminDistribuidora] = empresaConAdministrador(['nombre' => 'Distribuidora Norte']);

    $this->proveedor = ProveedorExterno::query()->firstOrCreate(
        ['codigo' => 'cyclone'],
        ['nombre' => 'Cyclone', 'driver' => 'cyclone', 'base_url' => 'https://cyclone.test/api/v1', 'activo' => true]
    );

    $unidad = function (int $empresaId, string $abreviatura, int $sin): UnidadMedida {
        $u = new UnidadMedida(['nombre' => $abreviatura, 'abreviatura' => $abreviatura, 'admite_decimales' => $abreviatura !== 'und.', 'unidad_medida_sin' => $sin]);
        $u->empresa_id = $empresaId;
        $u->save();

        return $u;
    };
    $this->gramos = $unidad($this->cyclone->id, 'g', 17);
    $this->litros = $unidad($this->cyclone->id, 'L', 28);
    $this->und = $unidad($this->cyclone->id, 'und.', 57);

    $linea = new Categoria(['nombre' => 'Cuidado Personal']);
    $linea->empresa_id = $this->cyclone->id;
    $linea->save();
    $this->linea = $linea;
});

/** Producto de Cyclone migrado desde su sistema anterior: guarda su id de origen como hace la migración. */
function lcProductoMigradoCyclone(object $test, string $origenId, array $atributos): Producto
{
    $producto = Producto::factory()->enUnidad($atributos['unidad'] ?? $test->und)->create(collect($atributos)->except('unidad')->all());
    DB::table('migracion_origenes')->insert([
        'empresa_id' => $test->cyclone->id, 'sistema' => MigrarCyclone::SISTEMA, 'entidad' => 'producto',
        'origen_id' => $origenId, 'destino_id' => $producto->id,
    ]);

    return $producto;
}

function lcMarcarCyclone(object $test): void
{
    app(MarcarEmpresaProveedora::class)->marcar($test->superadmin, $test->cyclone, $test->proveedor);
}

test('solo el superadmin marca y desmarca a Cyclone, con auditoría y el driver correcto', function () {
    expect(fn () => app(MarcarEmpresaProveedora::class)->marcar($this->adminCyclone, $this->cyclone, $this->proveedor))
        ->toThrow(AuthorizationException::class);

    lcMarcarCyclone($this);

    expect($this->proveedor->fresh()->driver)->toBe('mozistock')
        ->and(ProveedorExternoEmpresa::query()->where('proveedor_externo_id', $this->proveedor->id)->value('empresa_id'))->toBe($this->cyclone->id)
        ->and(Auditoria::query()->where('accion', 'proveedor_externo.empresa_marcada')->where('empresa_id', $this->cyclone->id)->exists())->toBeTrue();

    // Repetir (doble clic) no crea otra fila ni otra auditoría.
    lcMarcarCyclone($this);
    expect(ProveedorExternoEmpresa::query()->count())->toBe(1)
        ->and(Auditoria::query()->where('accion', 'proveedor_externo.empresa_marcada')->count())->toBe(1);

    expect(fn () => app(MarcarEmpresaProveedora::class)->desmarcar($this->adminCyclone, $this->proveedor))
        ->toThrow(AuthorizationException::class);

    app(MarcarEmpresaProveedora::class)->desmarcar($this->superadmin, $this->proveedor);

    expect($this->proveedor->fresh()->driver)->toBe('cyclone')
        ->and(ProveedorExternoEmpresa::query()->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'proveedor_externo.empresa_desmarcada')->exists())->toBeTrue();
});

test('no se marca una distribuidora, una empresa inactiva ni una segunda empresa', function () {
    app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->distribuidora, $this->proveedor, true);

    expect(fn () => app(MarcarEmpresaProveedora::class)->marcar($this->superadmin, $this->distribuidora, $this->proveedor))
        ->toThrow(ValidationException::class);

    [$inactiva] = empresaConAdministrador(['activa' => false]);
    expect(fn () => app(MarcarEmpresaProveedora::class)->marcar($this->superadmin, $inactiva, $this->proveedor))
        ->toThrow(ValidationException::class);

    lcMarcarCyclone($this);
    [$otra] = empresaConAdministrador();
    expect(fn () => app(MarcarEmpresaProveedora::class)->marcar($this->superadmin, $otra, $this->proveedor))
        ->toThrow(ValidationException::class);

    // Y al revés: la empresa marcada no puede vincularse como distribuidora.
    expect(fn () => app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->cyclone, $this->proveedor, true))
        ->toThrow(ValidationException::class);

    expect(ProveedorExternoEmpresa::query()->pluck('empresa_id')->all())->toBe([$this->cyclone->id]);
});

test('MoziStockFuente entrega solo productos activos de venta, con la clave del sistema anterior o mz-, sin precios', function () {
    $migrado = lcProductoMigradoCyclone($this, '101', [
        'unidad' => $this->gramos, 'sku' => 'CYC-SH-350', 'nombre' => 'Shampoo Anticaspa', 'contenido' => '350',
        'categoria_id' => $this->linea->id, 'descripcion' => 'Limpieza profunda', 'precio_consumidor' => '25.00',
    ]);
    $porLitro = lcProductoMigradoCyclone($this, '102', ['unidad' => $this->litros, 'nombre' => 'Lavandina', 'tipo_venta' => 'medida']);
    $nuevo = Producto::factory()->enUnidad($this->und)->create(['sku' => 'NUEVO-1', 'nombre' => 'Esponja']);
    Producto::factory()->enUnidad($this->und)->create(['nombre' => 'Inactivo', 'activo' => false]);
    $materia = Producto::factory()->enUnidad($this->und)->create(['nombre' => 'Envase vacío']);
    DB::table('productos')->where('id', $materia->id)->update(['clase' => Producto::CLASE_MATERIA_PRIMA]);
    // Un producto de otra empresa nunca sale, aunque tenga una equivalencia con el mismo sistema.
    Producto::factory()->create(['empresa_id' => $this->distribuidora->id, 'nombre' => 'Ajeno']);

    lcMarcarCyclone($this);

    /** @var list<ProductoExternoDto> $dtos */
    $dtos = iterator_to_array(app(MoziStockFuente::class)->obtenerProductos($this->proveedor), false);
    $porClave = collect($dtos)->keyBy('externoId');

    expect(collect($dtos)->pluck('externoId')->sort()->values()->all())->toBe(['101', '102', 'mz-'.$nuevo->id])
        ->and($porClave['101']->nombre)->toBe('Shampoo Anticaspa')
        ->and($porClave['101']->codigo)->toBe('CYC-SH-350')
        ->and($porClave['101']->presentacion)->toBe('350g')
        ->and($porClave['101']->linea)->toBe('Cuidado Personal')
        ->and($porClave['101']->descripcion)->toBe('Limpieza profunda')
        ->and($porClave['101']->unidadSiat)->toBe('17')
        ->and($porClave['102']->presentacion)->toBe('L')
        ->and($porClave['mz-'.$nuevo->id]->presentacion)->toBe('und');

    // El DTO es una lista blanca: no tiene ninguna propiedad de precio, costo ni stock.
    $propiedades = array_keys(get_object_vars($porClave['101']));
    expect(collect($propiedades)->filter(fn (string $p): bool => (bool) preg_match('/precio|costo|stock/i', $p))->all())->toBe([]);
});

test('la presentación se interpreta igual que la de la API', function () {
    lcProductoMigradoCyclone($this, '101', ['unidad' => $this->gramos, 'nombre' => 'Shampoo', 'contenido' => '350']);
    lcProductoMigradoCyclone($this, '102', ['unidad' => $this->litros, 'nombre' => 'Lavandina', 'contenido' => '4.5']);
    lcProductoMigradoCyclone($this, '103', ['unidad' => $this->litros, 'nombre' => 'Suavizante', 'tipo_venta' => 'medida']);
    lcMarcarCyclone($this);

    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());

    $central = CatalogoExternoProducto::query()->get()->keyBy('externo_id');
    expect($central['101']->contenido)->toBe('350.000')
        ->and($central['101']->unidad_sugerida)->toBe('g')
        ->and($central['101']->tipo_venta)->toBe('unidad')
        ->and($central['102']->contenido)->toBe('4.500')
        ->and($central['102']->unidad_sugerida)->toBe('L')
        ->and($central['103']->contenido)->toBeNull()
        ->and($central['103']->unidad_sugerida)->toBe('L')
        ->and($central['103']->tipo_venta)->toBe('medida');
});

test('la foto se lee del almacenamiento de Cyclone y nunca de otra empresa', function () {
    Storage::disk('local')->put("empresas/{$this->cyclone->id}/productos/foto.png", base64_decode(LC_PNG_CYCLONE));
    $conFoto = lcProductoMigradoCyclone($this, '101', ['nombre' => 'Shampoo', 'imagen_path' => "empresas/{$this->cyclone->id}/productos/foto.png"]);

    Storage::disk('local')->put("empresas/{$this->distribuidora->id}/productos/ajena.png", base64_decode(LC_PNG_CYCLONE));
    $ajeno = Producto::factory()->create(['empresa_id' => $this->distribuidora->id, 'imagen_path' => "empresas/{$this->distribuidora->id}/productos/ajena.png"]);

    lcMarcarCyclone($this);
    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());

    $central = CatalogoExternoProducto::query()->where('externo_id', '101')->firstOrFail();
    expect($central->foto_url)->toStartWith('mozistock://producto/'.$conFoto->id.'?v=')
        ->and(Storage::disk('local')->get($central->foto_cache_path))->toBe(base64_decode(LC_PNG_CYCLONE));

    $fuente = app(MoziStockFuente::class);
    expect($fuente->descargarImagen(MoziStockFuente::urlFoto($ajeno->id, (string) $ajeno->imagen_path)))->toBeNull()
        ->and($fuente->descargarImagen('mozistock://producto/../../.env'))->toBeNull()
        ->and($fuente->descargarImagen('https://otro.test/foto.png'))->toBeNull();

    // Si Cyclone cambia la foto, cambia la URL y la copia central se renueva.
    Storage::disk('local')->put("empresas/{$this->cyclone->id}/productos/nueva.png", base64_decode(LC_PNG_CYCLONE));
    DB::table('productos')->where('id', $conFoto->id)->update(['imagen_path' => "empresas/{$this->cyclone->id}/productos/nueva.png"]);
    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());
    expect($central->fresh()->foto_url)->not->toBe($central->foto_url);
});

test('una distribuidora con productos enlazados no duplica nada ni pierde precio ni stock', function () {
    // Antes de marcar: la distribuidora tiene el producto 101 enlazado desde la API, con su precio.
    app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->distribuidora, $this->proveedor, true);
    Http::fake(['https://cyclone.test/api/v1/catalogo/productos*' => Http::response([
        'data' => [
            ['id' => 101, 'codigo' => 'CYC-SH-350', 'nombre' => 'Shampoo Anticaspa', 'presentacion' => '350gr', 'linea' => 'Cuidado Personal', 'estado' => 1],
            ['id' => 103, 'codigo' => 'CYC-OLD', 'nombre' => 'Producto que Cyclone ya no vende', 'presentacion' => 'und', 'estado' => 1],
        ],
        'meta' => ['last_page' => 1],
    ])]);
    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());
    app(SincronizarEmpresa::class)->ejecutar($this->distribuidora, $this->proveedor->fresh(), $this->adminDistribuidora, ['101']);

    $local = Producto::withoutGlobalScopes()->where('empresa_id', $this->distribuidora->id)->firstOrFail();
    DB::table('productos')->where('id', $local->id)->update(['precio_consumidor' => '31.50']);
    $stockAntes = DB::table('stock_niveles')->where('empresa_id', $this->distribuidora->id)->get()->toArray();

    // Cyclone ya trabaja en MoziStock: 101 migrado, 103 desactivado y uno nuevo.
    lcProductoMigradoCyclone($this, '101', ['unidad' => $this->gramos, 'sku' => 'CYC-SH-350', 'nombre' => 'Shampoo Anticaspa', 'contenido' => '350', 'categoria_id' => $this->linea->id]);
    lcProductoMigradoCyclone($this, '103', ['nombre' => 'Producto que Cyclone ya no vende', 'activo' => false]);
    $nuevo = Producto::factory()->enUnidad($this->und)->create(['nombre' => 'Esponja']);

    lcMarcarCyclone($this);
    $res = app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());
    app(SincronizarEmpresa::class)->ejecutar($this->distribuidora, $this->proveedor->fresh(), $this->adminDistribuidora, soloActualizarVinculados: true);

    expect($res['descontinuados'])->toBe(1)
        ->and(CatalogoExternoProducto::query()->where('externo_id', '103')->value('disponible'))->toBeFalse()
        ->and(CatalogoExternoProducto::query()->where('externo_id', 'mz-'.$nuevo->id)->value('disponible'))->toBeTrue()
        ->and(CatalogoExternoProducto::query()->count())->toBe(3);

    $productosDistribuidora = Producto::withoutGlobalScopes()->where('empresa_id', $this->distribuidora->id)->get();
    expect($productosDistribuidora)->toHaveCount(1)
        ->and($productosDistribuidora->first()->id)->toBe($local->id)
        ->and($productosDistribuidora->first()->precio_consumidor)->toBe('31.50')
        ->and(ProductoVinculoExterno::withoutGlobalScopes()->where('empresa_id', $this->distribuidora->id)->pluck('externo_id')->all())->toBe(['101'])
        ->and(DB::table('stock_niveles')->where('empresa_id', $this->distribuidora->id)->get()->toArray())->toEqual($stockAntes);
});

test('sin empresa marcada el catálogo sigue saliendo de la API', function () {
    Http::fake(['https://cyclone.test/api/v1/catalogo/productos*' => Http::response([
        'data' => [['id' => 201, 'nombre' => 'Desde la API', 'presentacion' => '1L', 'estado' => 1]],
        'meta' => ['last_page' => 1],
    ])]);
    lcProductoMigradoCyclone($this, '101', ['nombre' => 'No debe salir']);

    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());

    expect(CatalogoExternoProducto::query()->pluck('externo_id')->all())->toBe(['201']);
    Http::assertSentCount(1);
});

test('la ventana de Superadmin marca, ofrece actualizar el catálogo y desmarca', function () {
    lcProductoMigradoCyclone($this, '101', ['nombre' => 'Shampoo']);

    Livewire::actingAs($this->superadmin)->test(Empresas::class)
        ->assertSee('Marcar como Cyclone')
        ->assertDontSee('Es Cyclone');

    $ventana = Livewire::actingAs($this->superadmin)->test(VentanaMarcar::class)
        ->dispatch('marcar-cyclone', empresa: $this->cyclone->id)
        ->assertSee('Marcar Cyclone SRL como Cyclone')
        ->call('marcar')
        ->assertDispatched('proveedora-cambiada')
        ->assertSee('Actualizar el catálogo ahora')
        ->call('actualizarCatalogo')
        ->assertSee('Catálogo actualizado: 1 productos');

    expect(CatalogoExternoProducto::query()->pluck('externo_id')->all())->toBe(['101']);

    Livewire::actingAs($this->superadmin)->test(Empresas::class)
        ->assertSee('Es Cyclone')
        ->assertDontSee('Marcar como Cyclone');

    $ventana->call('cerrar')
        ->dispatch('marcar-cyclone', empresa: $this->cyclone->id)
        ->assertSee('Desmarcar Cyclone SRL como Cyclone')
        ->call('desmarcar');

    expect($this->proveedor->fresh()->driver)->toBe('cyclone');
});

test('un administrador no abre la ventana ni marca aunque llame a la acción', function () {
    Livewire::actingAs($this->adminCyclone)->test(VentanaMarcar::class)
        ->dispatch('marcar-cyclone', empresa: $this->cyclone->id)
        ->assertForbidden();

    expect(ProveedorExternoEmpresa::query()->exists())->toBeFalse()
        ->and(EmpresaProveedorExterno::withoutGlobalScopes()->exists())->toBeFalse();
});
