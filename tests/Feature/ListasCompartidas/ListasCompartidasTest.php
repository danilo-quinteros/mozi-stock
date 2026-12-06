<?php

use App\Domain\CatalogoExterno\Actions\DescargarCatalogoCentral;
use App\Domain\CatalogoExterno\Actions\SincronizarEmpresa;
use App\Domain\CatalogoExterno\Actions\VincularEmpresaProveedor;
use App\Domain\ListasCompartidas\Actions\Compartir;
use App\Domain\ListasCompartidas\Actions\MarcarEmpresaProveedora;
use App\Domain\ListasCompartidas\Codigo;
use App\Domain\ListasCompartidas\ResolverLista;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Enums\Permiso;
use App\Livewire\Compras\NuevaCompra;
use App\Livewire\Pedidos\Editor;
use App\Livewire\Ventas\Detalle;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\ListaCompartida;
use App\Models\ListaCompartidaCliente;
use App\Models\Producto;
use App\Models\ProductoVinculoExterno;
use App\Models\Proveedor;
use App\Models\ProveedorExterno;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    RateLimiter::clear('x');

    $this->superadmin = User::factory()->superadmin()->create();
    [$this->cyclone, $this->adminCyclone] = empresaConAdministrador(['nombre' => 'Cyclone SRL']);
    [$this->dist, $this->adminDist] = empresaConAdministrador(['nombre' => 'Distribuidora Norte', 'nit' => '4455667']);
    [$this->dist2, $this->adminDist2] = empresaConAdministrador(['nombre' => 'Distribuidora Sur']);
    [$this->ajena, $this->adminAjena] = empresaConAdministrador(['nombre' => 'Empresa Ajena']);

    $this->sucCyclone = Sucursal::factory()->create(['empresa_id' => $this->cyclone->id]);
    $this->sucDist = Sucursal::factory()->create(['empresa_id' => $this->dist->id]);
    $this->sucDist2 = Sucursal::factory()->create(['empresa_id' => $this->dist2->id]);

    $this->proveedor = ProveedorExterno::query()->firstOrCreate(
        ['codigo' => 'cyclone'],
        ['nombre' => 'Cyclone', 'driver' => 'cyclone', 'base_url' => 'https://cyclone.test/api/v1', 'activo' => true]
    );

    $und = new UnidadMedida(['nombre' => 'Unidad', 'abreviatura' => 'und.', 'admite_decimales' => false, 'unidad_medida_sin' => 57]);
    $und->empresa_id = $this->cyclone->id;
    $und->save();
    $this->und = $und;

    // Cyclone: un producto migrado (clave 101), uno nuevo (mz-…) que la distribuidora aún no tiene.
    $this->shampoo = Producto::factory()->enUnidad($und)->create(['sku' => 'CYC-SH', 'nombre' => 'Shampoo Anticaspa', 'precio_consumidor' => '12.35']);
    DB::table('migracion_origenes')->insert(['empresa_id' => $this->cyclone->id, 'sistema' => MigrarCyclone::SISTEMA,
        'entidad' => 'producto', 'origen_id' => '101', 'destino_id' => $this->shampoo->id]);
    $this->esponja = Producto::factory()->enUnidad($und)->create(['sku' => 'CYC-ESP', 'nombre' => 'Esponja', 'precio_consumidor' => '5.00']);
    $cliente = new Cliente(['nombre' => 'Distribuidora Norte (cliente)', 'documento' => '4455667']);
    $cliente->empresa_id = $this->cyclone->id;
    $cliente->activo = true;
    $cliente->save();
    $this->clienteNit = $cliente;

    app(MarcarEmpresaProveedora::class)->marcar($this->superadmin, $this->cyclone, $this->proveedor);
    app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->dist, $this->proveedor, true);
    app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->dist2, $this->proveedor, true);
    app(DescargarCatalogoCentral::class)->ejecutar($this->proveedor->fresh());

    // Las dos distribuidoras tienen el shampoo enlazado; la primera, además, un producto propio.
    app(SincronizarEmpresa::class)->ejecutar($this->dist, $this->proveedor->fresh(), $this->adminDist, ['101']);
    app(SincronizarEmpresa::class)->ejecutar($this->dist2, $this->proveedor->fresh(), $this->adminDist2, ['101']);
    $this->shampooDist = Producto::withoutGlobalScopes()->findOrFail(ProductoVinculoExterno::withoutGlobalScopes()
        ->where('empresa_id', $this->dist->id)->where('externo_id', '101')->value('producto_id'));
    $this->propioDist = productoDe($this->dist, ['nombre' => 'Trapo propio']);
});

/** Línea de la pantalla Nueva compra, como la arma nuevaLinea(). */
function lcLineaCompra(Producto $producto, string $cantidad): array
{
    return ['id' => $producto->id, 'cantidad' => $cantidad, 'costo' => '', 'uid' => 'l'.Str::lower(Str::random(10)), 'lote' => '', 'vencimiento' => '', 'precio' => ''];
}

/** La distribuidora comparte su compra sin guardar desde la pantalla; devuelve el código. */
function lcCompartirCompra(object $t, array $lineas): string
{
    $pantalla = Livewire::actingAs($t->adminDist)->test(NuevaCompra::class)
        ->assertSee('Compartir con Cyclone')
        ->set('lineas', $lineas)
        ->call('compartirLista');

    return (string) $pantalla->get('compartidaCodigo');
}

/** Conteo de las tablas que compartir y cargar nunca deben tocar (§ 9, «Sin efectos»). */
function lcHuellaSinEfectos(): array
{
    return collect(['pedidos', 'ventas', 'compras', 'stock_niveles', 'movimientos_caja', 'cuentas_pagar', 'pagos_venta'])
        ->mapWithKeys(fn (string $t): array => [$t => DB::table($t)->count()])->all();
}

test('L1: la distribuidora comparte solo productos de Cyclone y Cyclone los carga en su pedido sin vender ni mover stock', function () {
    $huella = lcHuellaSinEfectos();
    $codigo = lcCompartirCompra($this, [lcLineaCompra($this->shampooDist, '3'), lcLineaCompra($this->propioDist, '2')]);

    $lista = ListaCompartida::query()->where('codigo', $codigo)->firstOrFail();
    expect($codigo)->toMatch('/^CY-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/')
        ->and($lista->lineas)->toBe([['clave' => '101', 'nombre' => $this->shampooDist->nombre, 'cantidad' => '3', 'precio' => null]])
        ->and($lista->empresa_destino_id)->toBe($this->cyclone->id)
        ->and($lista->vence_en->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'lista_compartida.creada')->where('empresa_id', $this->dist->id)->exists())->toBeTrue();

    Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)
        ->set('lineas', [lcLineaCompra($this->shampooDist, '3'), lcLineaCompra($this->propioDist, '2')])
        ->call('compartirLista')
        ->assertSee('Trapo propio')
        ->assertSee('Enviar por WhatsApp');

    $pedido = Livewire::actingAs($this->adminCyclone)->test(Editor::class)
        ->assertSee('Cargar desde código')
        ->call('abrirCargaLista')
        ->set('listaCodigo', strtolower(str_replace('-', ' ', $codigo)))
        ->call('buscarLista')
        ->assertHasNoErrors()
        ->assertSee('Distribuidora Norte')
        ->assertSee('Shampoo Anticaspa')
        ->assertSee('mismo NIT')
        ->call('cargarLista');

    expect($pedido->get('lineas'))->toHaveCount(1)
        ->and($pedido->get('lineas')[0]['id'])->toBe($this->shampoo->id)
        ->and($pedido->get('lineas')[0]['cantidad'])->toBe('3')
        ->and($pedido->get('lineas')[0]['tipo_precio'])->toBe('consumidor')
        ->and($pedido->get('cliente_id'))->toBe($this->clienteNit->id)
        ->and(lcHuellaSinEfectos())->toBe($huella)
        ->and(Auditoria::query()->where('accion', 'lista_compartida.cargada')->where('empresa_id', $this->cyclone->id)->exists())->toBeTrue();

    // El cliente se recuerda para la próxima lista.
    $pedido->assertSee('Recordar este cliente para Distribuidora Norte')->call('recordarClienteLista');
    expect(ListaCompartidaCliente::query()->where('empresa_distribuidora_id', $this->dist->id)->value('cliente_id'))->toBe($this->clienteNit->id);

    // Cargar dos veces se puede, con aviso.
    Livewire::actingAs($this->adminCyclone)->test(Editor::class)
        ->call('abrirCargaLista')->set('listaCodigo', $codigo)->call('buscarLista')
        ->assertSee('Ya cargaste esta lista')
        ->assertSee('recordado');
});

test('L1: el enlace abre Nuevo pedido con la lista lista para cargar', function () {
    $codigo = lcCompartirCompra($this, [lcLineaCompra($this->shampooDist, '2')]);

    $this->actingAs($this->adminCyclone)->get(route('listas-compartidas.abrir', $codigo))
        ->assertRedirect(route('pedidos.crear', ['lista' => $codigo]));
    $this->actingAs($this->adminDist)->get(route('listas-compartidas.abrir', $codigo))
        ->assertRedirect(route('compras.crear', ['lista' => $codigo]));
    $this->actingAs($this->adminAjena)->get(route('listas-compartidas.abrir', $codigo))
        ->assertRedirect(route('dashboard'));

    Livewire::withQueryParams(['lista' => $codigo])->actingAs($this->adminCyclone)->test(Editor::class)
        ->assertSet('listaAbierta', true)
        ->assertSee('Shampoo Anticaspa')
        ->assertSee('Cargar en el pedido');
});

test('L1: una cantidad decimal en un producto por unidad queda fuera con aviso', function () {
    $codigo = lcCompartirCompra($this, [lcLineaCompra($this->shampooDist, '2.5')]);

    $pedido = Livewire::actingAs($this->adminCyclone)->test(Editor::class)
        ->call('abrirCargaLista')->set('listaCodigo', $codigo)->call('buscarLista')
        ->assertSee('Cantidad no válida')
        ->call('cargarLista');

    expect($pedido->get('lineas'))->toBe([]);
});

test('L2: Cyclone comparte una cotización con el precio final de línea y la distribuidora la carga como compra', function () {
    $this->actingAs($this->adminCyclone);
    $pedido = crearPedido($this->adminCyclone, $this->sucCyclone, [
        ['producto_id' => $this->shampoo->id, 'cantidad' => '4', 'descuento_tipo' => 'bs', 'descuento_valor' => '0.40'],
        ['producto_id' => $this->esponja->id, 'cantidad' => '10'],
    ], ['descuento_global_tipo' => 'bs', 'descuento_global_valor' => '5']);

    $codigo = (string) Livewire::actingAs($this->adminCyclone)->test(Editor::class, ['pedido' => $pedido])
        ->assertSee('Compartir')
        ->call('compartirLista')
        ->get('compartidaCodigo');

    $lista = ListaCompartida::query()->where('codigo', $codigo)->firstOrFail();
    // 12,35 × 4 − 0,40 = 49,00 → 12,25 por unidad; el descuento global (5) no entra.
    expect($lista->lineas)->toBe([
        ['clave' => '101', 'nombre' => 'Shampoo Anticaspa', 'cantidad' => '4', 'precio' => '12.25'],
        ['clave' => 'mz-'.$this->esponja->id, 'nombre' => 'Esponja', 'cantidad' => '10', 'precio' => '5.00'],
    ])->and($lista->empresa_destino_id)->toBeNull();

    $huella = lcHuellaSinEfectos();
    $compra = Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)
        ->call('abrirCargaLista')->set('listaCodigo', $codigo)->call('buscarLista')
        ->assertSee('Se agrega a tu catálogo')
        ->call('cargarLista');

    $esponjaDist = ProductoVinculoExterno::withoutGlobalScopes()->where('empresa_id', $this->dist->id)
        ->where('externo_id', 'mz-'.$this->esponja->id)->value('producto_id');
    $lineas = collect($compra->get('lineas'))->keyBy('id');

    expect($compra->get('proveedor_id'))->toBe((string) Proveedor::withoutGlobalScopes()->where('empresa_id', $this->dist->id)->where('documento', '7687402012')->value('id'))
        ->and($lineas[$this->shampooDist->id]['cantidad'])->toBe('4')
        ->and($lineas[$this->shampooDist->id]['costo'])->toBe('12.25')
        ->and($esponjaDist)->not->toBeNull()
        ->and($lineas[$esponjaDist]['costo'])->toBe('5.00')
        ->and(lcHuellaSinEfectos())->toBe($huella)
        ->and(Producto::withoutGlobalScopes()->whereKey($esponjaDist)->value('precio_consumidor'))->toBe('0.00');
});

test('L2: un vendedor no agrega productos al catálogo, y lo que aún no está en el catálogo queda fuera', function () {
    $vendedor = darExtras(User::factory()->vendedor($this->sucDist)->create(), Permiso::ComprasGestionar);
    // Producto creado después de la última descarga del catálogo: todavía no está.
    $nuevo = Producto::factory()->enUnidad($this->und)->create(['nombre' => 'Recién creado']);

    $this->actingAs($this->adminCyclone);
    $pedido = crearPedido($this->adminCyclone, $this->sucCyclone, [
        ['producto_id' => $this->shampoo->id, 'cantidad' => '1'],
        ['producto_id' => $this->esponja->id, 'cantidad' => '1'],
        ['producto_id' => $nuevo->id, 'cantidad' => '1'],
    ]);
    $lista = app(Compartir::class)->desdePedido($this->adminCyclone, $pedido)['lista'];

    $compra = Livewire::actingAs($vendedor)->test(NuevaCompra::class)
        ->call('abrirCargaLista')->set('listaCodigo', $lista->codigo)->call('buscarLista')
        ->assertSee('Pide al administrador que lo agregue a tu catálogo')
        ->assertSee('Todavía no está en el catálogo de Cyclone')
        ->call('cargarLista');

    expect(collect($compra->get('lineas'))->pluck('id')->all())->toBe([$this->shampooDist->id])
        ->and(ProductoVinculoExterno::withoutGlobalScopes()->where('empresa_id', $this->dist->id)->count())->toBe(1);
});

test('L2: Cyclone comparte una venta desde su detalle', function () {
    $this->actingAs($this->adminCyclone);
    cargarStock($this->adminCyclone, $this->sucCyclone, $this->shampoo, '10');
    $venta = confirmarVenta($this->adminCyclone, crearPedido($this->adminCyclone, $this->sucCyclone, [
        ['producto_id' => $this->shampoo->id, 'cantidad' => '2'],
    ]), ['metodo' => 'efectivo']);

    $codigo = (string) Livewire::actingAs($this->adminCyclone)->test(Detalle::class, ['venta' => $venta])
        ->call('compartirLista')
        ->assertSee('Lista compartida')
        ->get('compartidaCodigo');

    $lista = ListaCompartida::query()->where('codigo', $codigo)->firstOrFail();
    expect($lista->origen_tipo)->toBe('venta')
        ->and($lista->origen_id)->toBe($venta->id)
        ->and($lista->lineas[0])->toMatchArray(['clave' => '101', 'cantidad' => '2', 'precio' => '12.35']);
});

test('aislamiento: el código no da acceso a quien no es la otra parte', function () {
    $resolver = app(ResolverLista::class);
    $codigoL1 = lcCompartirCompra($this, [lcLineaCompra($this->shampooDist, '1')]);

    // Cliente de Cyclone enlazado a la distribuidora Norte: la lista L2 solo la carga ella.
    ListaCompartidaCliente::query()->insert(['empresa_distribuidora_id' => $this->dist->id, 'empresa_id' => $this->cyclone->id,
        'cliente_id' => $this->clienteNit->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->adminCyclone);
    $pedido = crearPedido($this->adminCyclone, $this->sucCyclone, [['producto_id' => $this->shampoo->id, 'cantidad' => '1']], ['cliente_id' => $this->clienteNit->id]);
    $l2 = app(Compartir::class)->desdePedido($this->adminCyclone, $pedido)['lista'];
    expect($l2->empresa_destino_id)->toBe($this->dist->id);

    $rechaza = function (User $actor, string $codigo, string $pantalla) use ($resolver): void {
        RateLimiter::clear('listas-compartidas:'.$actor->id);
        expect(fn () => $resolver->buscar($actor, $codigo, $pantalla))
            ->toThrow(ValidationException::class, 'Código no válido o vencido.');
    };

    $rechaza($this->adminAjena, $codigoL1, ResolverLista::PANTALLA_PEDIDO);
    $rechaza($this->adminAjena, $l2->codigo, ResolverLista::PANTALLA_COMPRA);
    $rechaza($this->adminDist2, $codigoL1, ResolverLista::PANTALLA_COMPRA); // una lista L1 no se carga en compras
    $rechaza($this->adminDist2, $l2->codigo, ResolverLista::PANTALLA_COMPRA); // tiene destino: la distribuidora Norte
    $rechaza($this->adminDist, $codigoL1, ResolverLista::PANTALLA_PEDIDO); // la distribuidora no es Cyclone
    $rechaza($this->adminCyclone, 'CY-ZZZZ-ZZZZ', ResolverLista::PANTALLA_PEDIDO);

    // La distribuidora Norte sí carga su lista L2.
    expect($resolver->buscar($this->adminDist, $l2->codigo, ResolverLista::PANTALLA_COMPRA)->id)->toBe($l2->id);

    // Vencida: igual que inexistente.
    ListaCompartida::query()->where('codigo', $codigoL1)->update(['vence_en' => now()->subMinute()]);
    $rechaza($this->adminCyclone, $codigoL1, ResolverLista::PANTALLA_PEDIDO);

    // Una distribuidora desvinculada deja de ser la otra parte.
    ListaCompartida::query()->where('codigo', $codigoL1)->update(['vence_en' => now()->addDay()]);
    app(VincularEmpresaProveedor::class)->ejecutar($this->superadmin, $this->dist, $this->proveedor, false);
    $rechaza($this->adminCyclone, $codigoL1, ResolverLista::PANTALLA_PEDIDO);
    expect(fn () => app(Compartir::class)->desdeCompra($this->adminDist, [['id' => $this->shampooDist->id, 'cantidad' => '1']]))
        ->toThrow(AuthorizationException::class);

    // La empresa ajena no ve ningún botón.
    Livewire::actingAs($this->adminAjena)->test(NuevaCompra::class)->assertDontSee('Compartir con Cyclone')->assertDontSee('Cargar desde código');
});

test('límite de intentos: 10 por minuto por usuario', function () {
    RateLimiter::clear('listas-compartidas:'.$this->adminCyclone->id);
    $resolver = app(ResolverLista::class);

    for ($i = 0; $i < 10; $i++) {
        try {
            $resolver->buscar($this->adminCyclone, 'CY-AAAA-AAA'.$i, ResolverLista::PANTALLA_PEDIDO);
        } catch (ValidationException) {
        }
    }

    expect(fn () => $resolver->buscar($this->adminCyclone, 'CY-AAAA-AAAA', ResolverLista::PANTALLA_PEDIDO))
        ->toThrow(ValidationException::class, 'Demasiados intentos');
});

test('una lista admite hasta 200 productos', function () {
    $lineas = [];
    $unidad = UnidadMedida::withoutGlobalScopes()->where('empresa_id', $this->dist->id)->firstOrFail();
    foreach (range(1, 201) as $n) {
        $id = DB::table('productos')->insertGetId(['empresa_id' => $this->dist->id, 'unidad_medida_id' => $unidad->id,
            'sku' => 'LIM-'.$n, 'nombre' => 'Producto límite '.$n, 'precio_consumidor' => '1.00', 'stock_minimo' => '0', 'activo' => true,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('producto_vinculos_externos')->insert(['empresa_id' => $this->dist->id, 'producto_id' => $id,
            'proveedor_externo_id' => $this->proveedor->id, 'externo_id' => 'x'.$n, 'sincronizado_en' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $lineas[] = ['id' => $id, 'cantidad' => '1'];
    }

    expect(fn () => app(Compartir::class)->desdeCompra($this->adminDist, $lineas))->toThrow(ValidationException::class, 'hasta 200');
    expect(app(Compartir::class)->desdeCompra($this->adminDist, array_slice($lineas, 0, 200))['lista']->lineas)->toHaveCount(200);
});

test('el código se normaliza desde lo que escribe o pega el usuario', function () {
    expect(Codigo::normalizar('cy 7f3k 92qd'))->toBe('CY-7F3K-92QD')
        ->and(Codigo::normalizar('https://app.mozistock.com/compartido/CY-7F3K-92QD'))->toBe('CY-7F3K-92QD')
        ->and(Codigo::normalizar('7F3K92QD'))->toBe('CY-7F3K-92QD')
        ->and(Codigo::normalizar('CY-0O1I-L000'))->toBeNull()
        ->and(Codigo::normalizar(''))->toBeNull();

    foreach (range(1, 50) as $_) {
        expect(Codigo::normalizar(Codigo::generar()))->not->toBeNull();
    }
});

test('sin empresa marcada como Cyclone no aparece ningún botón', function () {
    app(MarcarEmpresaProveedora::class)->desmarcar($this->superadmin, $this->proveedor);

    Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)
        ->assertDontSee('Compartir con Cyclone')->assertDontSee('Cargar desde código');
    Livewire::actingAs($this->adminCyclone)->test(Editor::class)
        ->assertDontSee('Cargar desde código');
});
