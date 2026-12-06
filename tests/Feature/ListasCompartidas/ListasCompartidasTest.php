<?php

use App\Domain\CatalogoExterno\Actions\DescargarCatalogoCentral;
use App\Domain\CatalogoExterno\Actions\SincronizarEmpresa;
use App\Domain\CatalogoExterno\Actions\VincularEmpresaProveedor;
use App\Domain\ListasCompartidas\Actions\ConvertirEnCompra;
use App\Domain\ListasCompartidas\Actions\ConvertirEnVenta;
use App\Domain\ListasCompartidas\Actions\EnviarLista;
use App\Domain\ListasCompartidas\Actions\MarcarEmpresaProveedora;
use App\Domain\ListasCompartidas\Actions\ResponderLista;
use App\Domain\ListasCompartidas\Codigo;
use App\Domain\Migracion\Cyclone\MigrarCyclone;
use App\Domain\Ventas\Actions\CancelarPedido;
use App\Enums\EstadoPedido;
use App\Enums\Permiso;
use App\Livewire\Compras\NuevaCompra;
use App\Livewire\ListasCompartidas\Bandeja;
use App\Livewire\ListasCompartidas\Ver;
use App\Livewire\Pedidos\Editor;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Compra;
use App\Models\ListaCompartida;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoVinculoExterno;
use App\Models\Proveedor;
use App\Models\ProveedorExterno;
use App\Models\Sucursal;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Listas compartidas V2 (ESPECIFICACION_LISTAS_COMPARTIDAS.md): pedido entre Cyclone y una distribuidora, con estados
 * y versión. Ninguna acción sobre la lista mueve stock ni dinero; solo «Convertir» abre la venta o la compra de siempre.
 */

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();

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

    // Cyclone: un producto migrado (clave 101) y uno nuevo (mz-…) que la distribuidora aún no tiene.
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
function lcLineaCompra(Producto $producto, string $cantidad, string $costo = ''): array
{
    return ['id' => $producto->id, 'cantidad' => $cantidad, 'costo' => $costo, 'uid' => 'l'.Str::lower(Str::random(10)), 'lote' => '', 'vencimiento' => '', 'precio' => ''];
}

/** Línea del editor de pedidos, como la arma nuevaLinea(). */
function lcLineaPedido(Producto $producto, string $cantidad, string $descuento = '0'): array
{
    return ['id' => $producto->id, 'cantidad' => $cantidad, 'tipo_precio' => 'consumidor', 'descuento_tipo' => 'bs', 'descuento_valor' => $descuento];
}

/** Conteo de las tablas que una lista nunca debe tocar (§ 8, «Sin efectos»). */
function lcHuellaSinEfectos(): array
{
    return collect(['pedidos', 'pedido_items', 'ventas', 'compras', 'stock_niveles', 'movimientos_caja', 'cuentas_pagar', 'pagos_venta'])
        ->mapWithKeys(fn (string $t): array => [$t => DB::table($t)->count()])->all();
}

/** La distribuidora envía su compra sin guardar desde la pantalla; devuelve la lista. */
function lcEnviarDesdeCompra(object $t, array $lineas): ListaCompartida
{
    Livewire::actingAs($t->adminDist)->test(NuevaCompra::class)
        ->set('lineas', $lineas)
        ->assertSee('Enviar a Cyclone')
        ->call('revisarEnvioCyclone')
        ->assertSee('Esto no se guarda como compra')
        ->call('enviarACyclone')
        ->assertRedirect();
    session()->forget('aviso'); // lo consume la página de la lista tras la redirección

    return ListaCompartida::query()->latest('id')->firstOrFail();
}

/** Cyclone envía un pedido sin guardar a la distribuidora Norte (propuesta por el NIT del cliente); devuelve la lista. */
function lcEnviarDesdePedido(object $t, array $lineas): ListaCompartida
{
    Livewire::actingAs($t->adminCyclone)->test(Editor::class)
        ->set('lineas', $lineas)
        ->call('seleccionarCliente', $t->clienteNit->id)
        ->call('revisarEnvioDistribuidora')
        ->assertSet('listaDistribuidora', (string) $t->dist->id)
        ->assertSee('Esto no es una venta')
        ->call('enviarADistribuidora')
        ->assertRedirect();
    session()->forget('aviso'); // lo consume la página de la lista tras la redirección

    return ListaCompartida::query()->latest('id')->firstOrFail();
}

test('flujo A: la distribuidora envía su compra sin guardar, Cyclone la revisa y la distribuidora la acepta, sin mover nada', function () {
    $huella = lcHuellaSinEfectos();
    $lista = lcEnviarDesdeCompra($this, [lcLineaCompra($this->shampooDist, '3', '10.50'), lcLineaCompra($this->propioDist, '2', '1')]);

    expect($lista->codigo)->toMatch('/^CY-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/')
        ->and($lista->estado)->toBe(ListaCompartida::PENDIENTE_CYCLONE)
        ->and($lista->iniciada_por)->toBe(ListaCompartida::INICIA_DISTRIBUIDORA)
        ->and($lista->empresa_cyclone_id)->toBe($this->cyclone->id)
        ->and($lista->empresa_distribuidora_id)->toBe($this->dist->id)
        ->and($lista->lineas)->toBe([['clave' => '101', 'nombre' => $this->shampooDist->nombre, 'cantidad' => '3', 'precio' => '10.50']])
        ->and($lista->vence_en->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'lista_compartida.enviada')->where('empresa_id', $this->dist->id)->exists())->toBeTrue();

    // La distribuidora espera; no puede aceptar todavía.
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Esperando a Cyclone')->assertDontSee('¿Estás de acuerdo con la lista?');

    // Cyclone la revisa: cambia cantidad y precio, y la envía.
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Por revisar')
        ->assertSet('lineas.0.precio', '10.50')
        ->set('lineas.0.cantidad', '4')
        ->set('lineas.0.precio', '11.9')
        ->call('enviar')
        ->assertHasNoErrors()
        ->assertSee('Esperando a la distribuidora');

    $lista->refresh();
    expect($lista->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and($lista->version)->toBe(2)
        ->and($lista->lineas)->toBe([['clave' => '101', 'nombre' => 'Shampoo Anticaspa', 'cantidad' => '4', 'precio' => '11.90']]);

    // La distribuidora la acepta: queda cerrada.
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Por aceptar')
        ->assertSee('47,60')
        ->call('aceptar')
        ->assertSee('Convertir en compra');

    expect($lista->refresh()->estado)->toBe(ListaCompartida::ACEPTADA)
        ->and($lista->respondida_por)->toBe($this->adminDist->id)
        ->and(lcHuellaSinEfectos())->toBe($huella)
        ->and(fn () => app(ResponderLista::class)->revisar($this->adminCyclone, $lista->id, 2, [['clave' => '101', 'cantidad' => '1', 'precio' => '1']]))
        ->toThrow(ValidationException::class, 'ya fue aceptada');
});

test('flujo B: Cyclone envía su pedido sin guardar y la distribuidora solo acepta o rechaza', function () {
    $huella = lcHuellaSinEfectos();
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '4', '0.40'), lcLineaPedido($this->esponja, '10')]);

    // 12,35 × 4 − 0,40 = 49,00 → 12,25 por unidad. El pedido no se guardó.
    expect($lista->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and($lista->iniciada_por)->toBe(ListaCompartida::INICIA_CYCLONE)
        ->and($lista->empresa_distribuidora_id)->toBe($this->dist->id)
        ->and($lista->lineas)->toBe([
            ['clave' => '101', 'nombre' => 'Shampoo Anticaspa', 'cantidad' => '4', 'precio' => '12.25'],
            ['clave' => 'mz-'.$this->esponja->id, 'nombre' => 'Esponja', 'cantidad' => '10', 'precio' => '5.00'],
        ])
        ->and(lcHuellaSinEfectos())->toBe($huella);

    // La distribuidora no puede modificarla.
    expect(fn () => app(ResponderLista::class)->revisar($this->adminDist, $lista->id, 1, []))->toThrow(AuthorizationException::class);

    // Otra distribuidora no la ve.
    $this->actingAs($this->adminDist2)->get(route('listas-compartidas.ver', $lista->codigo))->assertNotFound();

    // Rechazar pide el motivo.
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('99,00')
        ->set('confirmandoRechazo', true)
        ->assertSee('Motivo del rechazo')
        ->set('motivoRechazo', '   ')
        ->call('rechazar')
        ->assertHasErrors('motivo')
        ->assertSet('confirmandoRechazo', true)
        ->set('motivoRechazo', 'Faltan 2 cajas de shampoo.')
        ->call('rechazar')
        ->assertHasNoErrors()
        ->assertSee('Lista rechazada')
        ->assertSee('Faltan 2 cajas de shampoo.');

    expect($lista->refresh()->estado)->toBe(ListaCompartida::RECHAZADA)
        ->and($lista->motivo_rechazo)->toBe('Faltan 2 cajas de shampoo.')
        ->and(Auditoria::query()->where('accion', 'lista_compartida.rechazada')->exists())->toBeTrue()
        ->and(fn () => app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1))->toThrow(ValidationException::class, 'rechazada')
        ->and(lcHuellaSinEfectos())->toBe($huella);
});

test('rechazada: Cyclone la corrige y la reenvía, y la versión sube solo si cambian las líneas', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '2')]);
    app(ResponderLista::class)->rechazar($this->adminDist, $lista->id, 1, 'Precio alto.');

    // Cyclone ve el motivo y la lista cuenta como «por atender».
    Livewire::actingAs($this->adminCyclone)->test(Bandeja::class)->assertSee('Por atender (1)');
    $pantalla = Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Motivo: Precio alto.')
        ->assertSee('Reenviar a la distribuidora')
        ->assertSee('Eliminar la lista');

    // Reenviar sin cambios no crea versión nueva.
    $pantalla->call('enviar')->assertHasNoErrors();
    expect($lista->refresh()->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and($lista->version)->toBe(1)
        ->and($lista->motivo_rechazo)->toBeNull()
        ->and($lista->respondida_por)->toBeNull();

    // Rechazada otra vez, Cyclone baja el precio: versión 2.
    app(ResponderLista::class)->rechazar($this->adminDist, $lista->id, 1, 'Sigue alto.');
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->set('lineas.0.precio', '11.50')->call('enviar')->assertHasNoErrors();
    expect($lista->refresh()->version)->toBe(2)
        ->and($lista->lineas[0]['precio'])->toBe('11.50');

    app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 2);
    expect($lista->refresh()->estado)->toBe(ListaCompartida::ACEPTADA);
});

test('Cyclone envía a revisión sin cambios: la versión no sube', function () {
    $lista = lcEnviarDesdeCompra($this, [lcLineaCompra($this->shampooDist, '3', '10.50')]);

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])->call('enviar')->assertHasNoErrors();

    expect($lista->refresh()->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)->and($lista->version)->toBe(1);
});

test('eliminar: solo Cyclone y solo una lista rechazada', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '1')]);

    expect(fn () => app(ResponderLista::class)->eliminar($this->adminCyclone, $lista->id))->toThrow(ValidationException::class, 'rechazada');
    app(ResponderLista::class)->rechazar($this->adminDist, $lista->id, 1, 'No lo pedimos.');
    expect(fn () => app(ResponderLista::class)->eliminar($this->adminDist, $lista->id))->toThrow(AuthorizationException::class);

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->set('confirmandoEliminar', true)
        ->assertSee('No se puede deshacer')
        ->call('eliminar')
        ->assertRedirect(route('listas-compartidas.index'));

    expect(ListaCompartida::query()->whereKey($lista->id)->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'lista_compartida.eliminada')->where('entidad_id', $lista->id)->value('antes'))
        ->toMatchArray(['codigo' => $lista->codigo, 'motivo_rechazo' => 'No lo pedimos.']);
    $this->actingAs($this->adminDist)->get(route('listas-compartidas.ver', $lista->codigo))->assertNotFound();
});

test('versión vieja: si Cyclone la cambió mientras la distribuidora la veía, aceptar se rechaza y ofrece ver la nueva', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '2')]);
    $pantalla = Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo]);

    app(ResponderLista::class)->revisar($this->adminCyclone, $lista->id, 1, [['clave' => '101', 'cantidad' => '5', 'precio' => '12.00']]);

    $pantalla->call('aceptar')
        ->assertSee('Cyclone cambió esta lista')
        ->assertSee('Ver la lista nueva');
    expect($lista->refresh()->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and(fn () => app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1))->toThrow(ValidationException::class, 'cambió');

    $pantalla->call('verNueva')->assertSee('60,00')->call('aceptar');
    expect($lista->refresh()->estado)->toBe(ListaCompartida::ACEPTADA)->and($lista->version)->toBe(2);
});

test('convertir en venta: cotización con los precios acordados y el cliente del NIT, sin duplicar', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '4', '0.40')]);
    app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1);
    $ventas = DB::table('ventas')->count();

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Distribuidora Norte aceptó la lista')
        ->call('convertirEnVenta')
        ->assertRedirect();

    $pedido = Pedido::withoutGlobalScopes()->findOrFail($lista->refresh()->pedido_id);
    $item = DB::table('pedido_items')->where('pedido_id', $pedido->id)->first();
    expect($pedido->estado)->toBe(EstadoPedido::Pendiente)
        ->and($pedido->empresa_id)->toBe($this->cyclone->id)
        ->and($pedido->cliente_id)->toBe($this->clienteNit->id)
        ->and($pedido->total)->toBe('49.00')
        ->and((string) $item->precio_unitario)->toBe('12.25')
        ->and(DB::table('ventas')->count())->toBe($ventas)
        ->and(Auditoria::query()->where('accion', 'lista_compartida.convertida_venta')->exists())->toBeTrue();

    // Repetir (doble clic, otra pestaña) devuelve la misma cotización.
    expect(app(ConvertirEnVenta::class)->ejecutar($this->adminCyclone, $lista->id)['pedido']->id)->toBe($pedido->id)
        ->and(Pedido::withoutGlobalScopes()->where('empresa_id', $this->cyclone->id)->count())->toBe(1);

    // El editor mantiene el precio acordado al guardar de nuevo.
    Livewire::actingAs($this->adminCyclone)->test(Editor::class, ['pedido' => $pedido])->call('guardar');
    expect((string) DB::table('pedido_items')->where('pedido_id', $pedido->id)->value('precio_unitario'))->toBe('12.25');

    // Si la cotización se cancela, se puede volver a convertir.
    $this->actingAs($this->adminCyclone);
    app(CancelarPedido::class)->ejecutar($this->adminCyclone, $pedido->fresh());
    $nuevo = app(ConvertirEnVenta::class)->ejecutar($this->adminCyclone, $lista->id)['pedido'];
    expect($nuevo->id)->not->toBe($pedido->id)->and($lista->refresh()->pedido_id)->toBe($nuevo->id);

    // La distribuidora no convierte en venta.
    expect(fn () => app(ConvertirEnVenta::class)->ejecutar($this->adminDist, $lista->id))->toThrow(AuthorizationException::class);
});

test('convertir en compra: Nueva compra llenada con Cyclone, una sola compra por lista, y concretada con la venta', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '4', '0.40'), lcLineaPedido($this->esponja, '10')]);

    expect(fn () => app(ConvertirEnCompra::class)->preparar($this->adminDist, $lista->id))->toThrow(ValidationException::class, 'aceptada');
    app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1);

    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('¿Recibiste los productos?')
        ->call('convertirEnCompra')
        ->assertRedirect(route('compras.crear', ['lista' => $lista->codigo]));

    // La esponja se agregó al catálogo (administrador).
    $esponjaDist = (int) ProductoVinculoExterno::withoutGlobalScopes()->where('empresa_id', $this->dist->id)
        ->where('externo_id', 'mz-'.$this->esponja->id)->value('producto_id');
    $proveedorId = (string) Proveedor::withoutGlobalScopes()->where('empresa_id', $this->dist->id)->where('documento', '7687402012')->value('id');

    $abrir = fn () => Livewire::withQueryParams(['lista' => $lista->codigo])->actingAs($this->adminDist)->test(NuevaCompra::class);
    $pantalla = $abrir()->assertSee('Compra desde la lista '.$lista->codigo)->assertDontSee('Enviar a Cyclone');
    $otraPestana = $abrir();
    $lineas = collect($pantalla->get('lineas'))->keyBy('id');

    expect($esponjaDist)->toBeGreaterThan(0)
        ->and($pantalla->get('proveedor_id'))->toBe($proveedorId)
        ->and($pantalla->get('referencia'))->toContain($lista->codigo)
        ->and($lineas[$this->shampooDist->id]['cantidad'])->toBe('4')
        ->and($lineas[$this->shampooDist->id]['costo'])->toBe('12.25')
        ->and($lineas[$esponjaDist]['costo'])->toBe('5.00');

    $compras = Compra::withoutGlobalScopes()->count();
    $pantalla->set('condicion', 'credito')->set('vencimiento', now()->addDays(15)->toDateString())
        ->call('revisar')->call('confirmar')->assertHasNoErrors()->assertRedirect();

    $compra = Compra::withoutGlobalScopes()->latest('id')->firstOrFail();
    expect(Compra::withoutGlobalScopes()->count())->toBe($compras + 1)
        ->and($compra->empresa_id)->toBe($this->dist->id)
        ->and($compra->total)->toBe('99.00')
        ->and($lista->refresh()->compra_id)->toBe($compra->id)
        ->and(Auditoria::query()->where('accion', 'lista_compartida.convertida_compra')->exists())->toBeTrue();

    // La otra pestaña ya no puede registrar una segunda compra de la misma lista: no se registra nada.
    $otraPestana->set('condicion', 'credito')->set('vencimiento', now()->addDays(15)->toDateString())
        ->call('revisar')->call('confirmar')->assertHasErrors('lineas')->assertSee('Esta lista ya se convirtió en compra.')->assertNoRedirect();
    expect(Compra::withoutGlobalScopes()->count())->toBe($compras + 1);

    // Abrir otra vez no llena nada.
    $abrir()->assertSet('listaCompraId', null)->assertSet('lineas', []);
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])->assertSee('Ver la compra');

    // Cyclone confirma su venta: la lista queda concretada para los dos.
    $this->actingAs($this->adminCyclone);
    cargarStock($this->adminCyclone, $this->sucCyclone, $this->shampoo, '10');
    cargarStock($this->adminCyclone, $this->sucCyclone, $this->esponja, '10');
    $pedido = app(ConvertirEnVenta::class)->ejecutar($this->adminCyclone, $lista->id)['pedido'];
    confirmarVenta($this->adminCyclone, $pedido, ['metodo' => 'efectivo']);

    Livewire::actingAs($this->adminDist)->test(Bandeja::class)->set('filtro', 'todas')->assertSee('Concretada');
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])->assertSee('Concretada')->assertSee('Ver la venta');
});

test('vencida: una lista pendiente sin cambios en 30 días ya no se responde y se conserva', function () {
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '1')]);
    DB::table('listas_compartidas')->where('id', $lista->id)->update(['vence_en' => now()->subMinute()]);

    expect(fn () => app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1))->toThrow(ValidationException::class, 'venció');
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])->assertSee('Lista vencida')->assertDontSee('Rechazar');
    Livewire::actingAs($this->adminDist)->test(Bandeja::class)->assertDontSee($lista->codigo)
        ->set('filtro', 'todas')->assertSee($lista->codigo)->assertSee('Vencida');
    expect(ListaCompartida::query()->whereKey($lista->id)->exists())->toBeTrue();
});

test('aislamiento: solo las dos empresas ven la lista, por URL, por id o por código', function () {
    $lista = lcEnviarDesdeCompra($this, [lcLineaCompra($this->shampooDist, '1')]);

    $this->actingAs($this->adminAjena)->get(route('listas-compartidas.ver', $lista->codigo))->assertNotFound();
    $this->actingAs($this->adminDist2)->get(route('listas-compartidas.ver', $lista->codigo))->assertNotFound();
    $this->actingAs($this->adminAjena)->get(route('listas-compartidas.index'))->assertForbidden();
    $this->actingAs($this->adminCyclone)->get(route('listas-compartidas.ver', strtolower($lista->codigo)))->assertOk();
    $this->actingAs($this->adminDist)->get(route('listas-compartidas.index'))->assertOk()->assertSee('Compras a Cyclone');

    expect(fn () => app(ResponderLista::class)->revisar($this->adminDist2, $lista->id, 1, []))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ConvertirEnCompra::class)->preparar($this->adminDist2, $lista->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(ResponderLista::class)->aceptar($this->adminDist2, $lista->id, 1))->toThrow(ModelNotFoundException::class);

    // Un vendedor de la distribuidora sin «Compras» no la abre.
    $sinCompras = User::factory()->vendedor($this->sucDist)->create();
    expect($sinCompras->tienePermiso(Permiso::ComprasGestionar))->toBeFalse();
    $this->actingAs($sinCompras)->get(route('listas-compartidas.ver', $lista->codigo))->assertForbidden();

    // Una empresa ajena no ve botones ni acceso.
    Livewire::actingAs($this->adminAjena)->test(NuevaCompra::class)->assertDontSee('Enviar a Cyclone');
    Livewire::actingAs($this->adminAjena)->test(Editor::class)->assertDontSee('Enviar a distribuidora');
    $this->actingAs($this->adminAjena)->get(route('compras.index'))->assertDontSee('Compras a Cyclone');

    // Cyclone no puede enviar a una empresa que no es su distribuidora.
    expect(fn () => app(EnviarLista::class)->desdePedido($this->adminCyclone, [lcLineaPedido($this->shampoo, '1')], null, $this->ajena->id))
        ->toThrow(ValidationException::class, 'Elige una distribuidora');
});

test('acceso en Compras y Pedidos con el número de listas por atender', function () {
    lcEnviarDesdeCompra($this, [lcLineaCompra($this->shampooDist, '1')]);

    $this->actingAs($this->adminCyclone)->get(route('pedidos.index'))->assertSee('Ventas a distribuidoras')->assertSee('data-acceso-listas', false);
    Livewire::actingAs($this->adminCyclone)->test(Bandeja::class)->assertSee('Por atender (1)')->assertSee('Distribuidora Norte');
    Livewire::actingAs($this->adminDist)->test(Bandeja::class)->assertSee('Por atender (0)');
});

test('una cantidad decimal en un producto por unidad no se envía, y Cyclone no puede escribirla al revisar', function () {
    Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)
        ->set('lineas', [lcLineaCompra($this->shampooDist, '2.5')])
        ->call('revisarEnvioCyclone')
        ->assertSee('cantidad no válida')
        ->assertSee('Ningún producto de esta compra es de Cyclone');

    $lista = lcEnviarDesdeCompra($this, [lcLineaCompra($this->shampooDist, '2')]);
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        // Sin costo de la distribuidora: precio mayorista de Cyclone (o el de consumidor).
        ->assertSet('lineas.0.precio', (string) ($this->shampoo->precio_mayorista ?? $this->shampoo->precio_consumidor))
        ->set('lineas.0.cantidad', '1.5')
        ->call('enviar')
        ->assertHasErrors('lineas.0.cantidad');
    expect($lista->refresh()->version)->toBe(1);
});

test('un vendedor no agrega productos a su catálogo: lo que no tiene queda fuera con aviso', function () {
    $vendedor = darExtras(User::factory()->vendedor($this->sucDist)->create(), Permiso::ComprasGestionar);
    $lista = lcEnviarDesdePedido($this, [lcLineaPedido($this->shampoo, '1'), lcLineaPedido($this->esponja, '1')]);
    app(ResponderLista::class)->aceptar($vendedor, $lista->id, 1);

    app(ConvertirEnCompra::class)->preparar($vendedor, $lista->id);
    $pantalla = Livewire::withQueryParams(['lista' => $lista->codigo])->actingAs($vendedor)->test(NuevaCompra::class)
        ->assertSee('Quedaron fuera')->assertSee('Esponja');

    expect(collect($pantalla->get('lineas'))->pluck('id')->all())->toBe([$this->shampooDist->id])
        ->and(ProductoVinculoExterno::withoutGlobalScopes()->where('empresa_id', $this->dist->id)->count())->toBe(1);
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

    expect(fn () => app(EnviarLista::class)->desdeCompra($this->adminDist, $lineas))->toThrow(ValidationException::class, 'hasta 200');
    expect(app(EnviarLista::class)->desdeCompra($this->adminDist, array_slice($lineas, 0, 200))->lineas)->toHaveCount(200);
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

    Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)->assertDontSee('Enviar a Cyclone');
    Livewire::actingAs($this->adminCyclone)->test(Editor::class)->assertDontSee('Enviar a distribuidora');
    $this->actingAs($this->adminDist)->get(route('compras.index'))->assertDontSee('Compras a Cyclone');
});
