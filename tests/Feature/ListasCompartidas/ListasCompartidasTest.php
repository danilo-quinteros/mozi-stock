<?php

use App\Domain\CatalogoExterno\Actions\DescargarCatalogoCentral;
use App\Domain\CatalogoExterno\Actions\SincronizarEmpresa;
use App\Domain\CatalogoExterno\Actions\VincularEmpresaProveedor;
use App\Domain\Compras\Actions\AnularCompra;
use App\Domain\Compras\Actions\CorregirCompra;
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
use App\Livewire\ListasCompartidas\Nueva;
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

/** Línea del formulario de la lista: cantidad y, en Cyclone, el precio (columna «costo» de la captura). */
function lcLinea(Producto $producto, string $cantidad, ?string $precio = null): array
{
    return ['id' => $producto->id, 'cantidad' => $cantidad] + ($precio === null ? [] : ['costo' => $precio]);
}

/** Conteo de las tablas que una lista nunca debe tocar (§ 8, «Sin efectos»). */
function lcHuellaSinEfectos(): array
{
    return collect(['pedidos', 'pedido_items', 'ventas', 'compras', 'stock_niveles', 'movimientos_caja', 'cuentas_pagar', 'pagos_venta'])
        ->mapWithKeys(fn (string $t): array => [$t => DB::table($t)->count()])->all();
}

/** La distribuidora envía su lista desde «Nueva compra» de Compras a Cyclone; devuelve la lista. */
function lcEnviarDistribuidora(object $t, array $lineas): ListaCompartida
{
    Livewire::actingAs($t->adminDist)->test(Nueva::class)
        ->assertSee('Nueva compra a Cyclone')
        ->set('lineas', $lineas)
        ->call('enviar')
        ->assertHasNoErrors()
        ->assertRedirect();
    session()->forget('aviso'); // lo consume la página de la lista tras la redirección

    return ListaCompartida::query()->latest('id')->firstOrFail();
}

/** Cyclone envía su lista a la distribuidora Norte desde «Nueva venta» de Ventas a distribuidoras; devuelve la lista. */
function lcEnviarCyclone(object $t, array $lineas): ListaCompartida
{
    Livewire::actingAs($t->adminCyclone)->test(Nueva::class)
        ->assertSee('Nueva venta a distribuidora')
        ->set('lineas', $lineas)
        ->set('distribuidora', (string) $t->dist->id)
        ->call('enviar')
        ->assertHasNoErrors()
        ->assertRedirect();
    session()->forget('aviso'); // lo consume la página de la lista tras la redirección

    return ListaCompartida::query()->latest('id')->firstOrFail();
}

test('flujo A: la distribuidora envía su lista sin precios, Cyclone la revisa y la distribuidora la acepta, sin mover nada', function () {
    $huella = lcHuellaSinEfectos();
    $lista = lcEnviarDistribuidora($this, [lcLinea($this->shampooDist, '3')]);

    expect($lista->codigo)->toMatch('/^CY-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/')
        ->and($lista->estado)->toBe(ListaCompartida::PENDIENTE_CYCLONE)
        ->and($lista->iniciada_por)->toBe(ListaCompartida::INICIA_DISTRIBUIDORA)
        ->and($lista->empresa_cyclone_id)->toBe($this->cyclone->id)
        ->and($lista->empresa_distribuidora_id)->toBe($this->dist->id)
        ->and($lista->lineas)->toBe([['clave' => '101', 'nombre' => $this->shampooDist->nombre, 'cantidad' => '3', 'precio' => null]])
        ->and($lista->vence_en->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'lista_compartida.enviada')->where('empresa_id', $this->dist->id)->exists())->toBeTrue();

    // La distribuidora espera; no puede aceptar todavía.
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Esperando a Cyclone')->assertDontSee('¿Estás de acuerdo con la lista?');

    // Cyclone la revisa: pone el precio (sugerido: mayorista o consumidor), cambia la cantidad y la envía.
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee('Por revisar')
        ->assertSet('lineas.0.precio', (string) ($this->shampoo->precio_mayorista ?? $this->shampoo->precio_consumidor))
        ->set('lineas.0.cantidad', '4')
        ->set('lineas.0.precio', '11.9')
        ->call('enviar')
        ->assertHasNoErrors()
        ->assertSee('Esperando a la distribuidora');

    $lista->refresh();
    // La primera revisión no crea versión: la distribuidora todavía no había visto precios.
    expect($lista->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and($lista->version)->toBe(1)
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
        ->and(fn () => app(ResponderLista::class)->revisar($this->adminCyclone, $lista->id, 1, [['clave' => '101', 'cantidad' => '1', 'precio' => '1']]))
        ->toThrow(ValidationException::class, 'ya fue aceptada');
});

test('flujo B: Cyclone envía su lista con precios y la distribuidora solo acepta o rechaza', function () {
    $huella = lcHuellaSinEfectos();
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '4', '12.25'), lcLinea($this->esponja, '10', '5')]);

    // 12,25 × 4 + 5,00 × 10 = 99,00. No se guardó ningún pedido.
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
    $this->actingAs($this->adminDist2)->get(route('compras-cyclone.ver', $lista->codigo))->assertNotFound();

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
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '2', '12.35')]);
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

test('versiones: reenviar sin cambios no la sube; cambiar una lista que la distribuidora ya vio, sí', function () {
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '2', '12.35')]);

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])->call('enviar')->assertHasNoErrors();
    expect($lista->refresh()->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)->and($lista->version)->toBe(1);

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->set('lineas.0.cantidad', '3')->call('enviar')->assertHasNoErrors();
    expect($lista->refresh()->version)->toBe(2);

    // Una lista de la distribuidora: la primera revisión de Cyclone pone precios y no cuenta como versión.
    $deDistribuidora = lcEnviarDistribuidora($this, [lcLinea($this->shampooDist, '1')]);
    app(ResponderLista::class)->revisar($this->adminCyclone, $deDistribuidora->id, 1, [['clave' => '101', 'cantidad' => '1', 'precio' => '12.00']]);
    expect($deDistribuidora->refresh()->version)->toBe(1)->and($deDistribuidora->lineas[0]['precio'])->toBe('12.00');
});

test('eliminar: solo Cyclone y solo una lista rechazada', function () {
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '1', '12.35')]);

    expect(fn () => app(ResponderLista::class)->eliminar($this->adminCyclone, $lista->id))->toThrow(ValidationException::class, 'rechazada');
    app(ResponderLista::class)->rechazar($this->adminDist, $lista->id, 1, 'No lo pedimos.');
    expect(fn () => app(ResponderLista::class)->eliminar($this->adminDist, $lista->id))->toThrow(AuthorizationException::class);

    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->set('confirmandoEliminar', true)
        ->assertSee('No se puede deshacer')
        ->call('eliminar')
        ->assertRedirect(route('ventas-distribuidoras.index'));

    expect(ListaCompartida::query()->whereKey($lista->id)->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'lista_compartida.eliminada')->where('entidad_id', $lista->id)->value('antes'))
        ->toMatchArray(['codigo' => $lista->codigo, 'motivo_rechazo' => 'No lo pedimos.']);
    $this->actingAs($this->adminDist)->get(route('compras-cyclone.ver', $lista->codigo))->assertNotFound();
});

test('versión vieja: si Cyclone la cambió mientras la distribuidora la veía, aceptar se rechaza y ofrece ver la nueva', function () {
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '2', '12.35')]);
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
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '4', '12.25')]);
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
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '4', '12.25'), lcLinea($this->esponja, '10', '5')]);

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

    // Corregir la compra pasa la lista a la corregida; anularla la deja libre para convertirse otra vez (29/12/2026).
    $corregida = app(CorregirCompra::class)->ejecutar($this->adminDist, $compra, [
        'motivo' => 'Llegaron menos esponjas', 'sucursal_id' => $compra->sucursal_id, 'proveedor_id' => $compra->proveedor_id, 'referencia' => $compra->referencia,
        'lineas' => [['producto_id' => $this->shampooDist->id, 'cantidad' => '4', 'costo' => '12.25'], ['producto_id' => $esponjaDist, 'cantidad' => '9', 'costo' => '5']],
        'condicion' => 'credito', 'vencimiento' => now()->addDays(15)->toDateString(), 'metodo' => null, 'efectivo' => null, 'electronico' => null, 'clave' => (string) Str::uuid(),
    ]);
    expect($lista->refresh()->compra_id)->toBe($corregida->id)->and($corregida->total)->toBe('94.00');
    app(AnularCompra::class)->ejecutar($this->adminDist, $corregida, ['motivo' => 'No llegó el pedido']);
    expect($lista->refresh()->compra_id)->toBeNull();
    $abrir()->assertSet('listaCompraId', $lista->id)->set('condicion', 'credito')->set('vencimiento', now()->addDays(15)->toDateString())
        ->call('revisar')->call('confirmar')->assertHasNoErrors();
    expect($lista->refresh()->compra_id)->toBe(Compra::withoutGlobalScopes()->latest('id')->value('id'));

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
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '1', '12.35')]);
    DB::table('listas_compartidas')->where('id', $lista->id)->update(['vence_en' => now()->subMinute()]);

    expect(fn () => app(ResponderLista::class)->aceptar($this->adminDist, $lista->id, 1))->toThrow(ValidationException::class, 'venció');
    Livewire::actingAs($this->adminDist)->test(Ver::class, ['codigo' => $lista->codigo])->assertSee('Lista vencida')->assertDontSee('Rechazar');
    Livewire::actingAs($this->adminDist)->test(Bandeja::class)->assertDontSee($lista->codigo)
        ->set('filtro', 'todas')->assertSee($lista->codigo)->assertSee('Vencida');
    expect(ListaCompartida::query()->whereKey($lista->id)->exists())->toBeTrue();
});

test('aislamiento: solo las dos empresas ven la lista, por URL, por id o por código', function () {
    $lista = lcEnviarDistribuidora($this, [lcLinea($this->shampooDist, '1')]);

    foreach (['compras-cyclone.ver', 'ventas-distribuidoras.ver'] as $ruta) {
        $this->actingAs($this->adminAjena)->get(route($ruta, $lista->codigo))->assertNotFound();
        $this->actingAs($this->adminDist2)->get(route($ruta, $lista->codigo))->assertNotFound();
    }
    $this->actingAs($this->adminAjena)->get(route('compras-cyclone.index'))->assertForbidden();
    $this->actingAs($this->adminAjena)->get(route('compras-cyclone.crear'))->assertForbidden();
    $this->actingAs($this->adminAjena)->get('/compartido/'.$lista->codigo)->assertForbidden();
    $this->actingAs($this->adminCyclone)->get(route('ventas-distribuidoras.ver', strtolower($lista->codigo)))->assertOk();
    $this->actingAs($this->adminDist)->get(route('compras-cyclone.index'))->assertOk()->assertSee('Compras a Cyclone');

    expect(fn () => app(ResponderLista::class)->revisar($this->adminDist2, $lista->id, 1, []))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ConvertirEnCompra::class)->preparar($this->adminDist2, $lista->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(ResponderLista::class)->aceptar($this->adminDist2, $lista->id, 1))->toThrow(ModelNotFoundException::class);

    // Un vendedor de la distribuidora sin «Compras» no la abre.
    $sinCompras = User::factory()->vendedor($this->sucDist)->create();
    expect($sinCompras->tienePermiso(Permiso::ComprasGestionar))->toBeFalse();
    $this->actingAs($sinCompras)->get(route('compras-cyclone.ver', $lista->codigo))->assertForbidden();

    // Una empresa ajena no ve el acceso en el menú.
    $this->actingAs($this->adminAjena)->get(route('compras.index'))->assertDontSee('data-test="nav-listas-compartidas"', false);

    // Cyclone no puede enviar a una empresa que no es su distribuidora, ni la distribuidora enviar como Cyclone.
    expect(fn () => app(EnviarLista::class)->deCyclone($this->adminCyclone, $this->ajena->id, [lcLinea($this->shampoo, '1', '1')]))
        ->toThrow(ValidationException::class, 'Elige una distribuidora')
        ->and(fn () => app(EnviarLista::class)->deCyclone($this->adminDist, $this->dist->id, [lcLinea($this->shampoo, '1', '1')]))
        ->toThrow(AuthorizationException::class);
});

test('acceso en el menú principal con las listas por atender, y URLs de cada lado', function () {
    $lista = lcEnviarDistribuidora($this, [lcLinea($this->shampooDist, '1')]);

    $this->actingAs($this->adminCyclone)->get(route('pedidos.index'))
        ->assertSee('data-test="nav-listas-compartidas"', false)
        ->assertSee(route('ventas-distribuidoras.index'))
        ->assertSee('data-test="nav-listas-pendientes"', false)
        ->assertDontSee('data-acceso-listas', false);
    $this->actingAs($this->adminDist)->get(route('compras.index'))
        ->assertSee(route('compras-cyclone.index'))
        ->assertDontSee('data-test="nav-listas-pendientes"', false);
    Livewire::actingAs($this->adminCyclone)->test(Bandeja::class)->assertSee('Por atender (1)')->assertSee('Distribuidora Norte')->assertSee('Nueva venta');
    Livewire::actingAs($this->adminDist)->test(Bandeja::class)->assertSee('Por atender (0)')->assertSee('Nueva compra');

    expect(route('compras-cyclone.index', absolute: false))->toBe('/compras-a-cyclone')
        ->and(route('ventas-distribuidoras.crear', absolute: false))->toBe('/ventas-a-distribuidoras/nueva');

    // Cada empresa abre la URL del otro lado (el enlace de WhatsApp) y pasa a la suya; también los enlaces anteriores.
    $this->actingAs($this->adminCyclone)->get(route('compras-cyclone.ver', $lista->codigo))->assertRedirect(route('ventas-distribuidoras.ver', $lista->codigo));
    $this->actingAs($this->adminCyclone)->get(route('compras-cyclone.index'))->assertRedirect(route('ventas-distribuidoras.index'));
    $this->actingAs($this->adminDist)->get(route('ventas-distribuidoras.crear'))->assertRedirect(route('compras-cyclone.crear'));
    $this->actingAs($this->adminDist)->get('/compartido/'.$lista->codigo)->assertRedirect(route('compras-cyclone.ver', $lista->codigo));
    $this->actingAs($this->adminCyclone)->get('/compartido')->assertRedirect(route('ventas-distribuidoras.index'));
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        ->assertSee(rawurlencode(route('compras-cyclone.ver', $lista->codigo)), false);
});

test('formulario de la distribuidora: solo productos de Cyclone, sin precios, y nada se envía a medias', function () {
    $huella = lcHuellaSinEfectos();
    $pantalla = Livewire::actingAs($this->adminDist)->test(Nueva::class)
        ->assertDontSee('Distribuidora')
        ->call('enviar')
        ->assertHasErrors('lineas')
        // El producto propio no es de Cyclone: el buscador no lo ofrece ni lo agrega.
        ->call('agregarProducto', $this->propioDist->id)
        ->assertSet('lineas', [])
        ->call('agregarProducto', $this->shampooDist->id)
        ->assertSet('lineas', [['id' => $this->shampooDist->id, 'cantidad' => '1']]);
    expect($pantalla->instance()->sugerencias->pluck('id')->all())->toBe([]);
    $pantalla->set('busqueda', 'Sham');
    expect($pantalla->instance()->sugerencias->pluck('id')->all())->toBe([$this->shampooDist->id]);

    // Manipulado desde el navegador: no se envía y dice qué corregir.
    $pantalla->set('lineas', [lcLinea($this->shampooDist, '2'), lcLinea($this->propioDist, '1')])
        ->call('enviar')
        ->assertHasErrors('lineas')
        ->assertSee('Trapo propio (no es de Cyclone)')
        ->assertNoRedirect();
    expect(ListaCompartida::query()->count())->toBe(0)->and(lcHuellaSinEfectos())->toBe($huella);
});

test('formulario de Cyclone: precio sugerido, distribuidora obligatoria y un doble clic crea una sola lista', function () {
    $huella = lcHuellaSinEfectos();
    $sugerido = (string) ($this->shampoo->precio_mayorista ?? $this->shampoo->precio_consumidor);
    $pantalla = Livewire::actingAs($this->adminCyclone)->test(Nueva::class)
        ->call('agregarProducto', $this->shampoo->id)
        ->assertSet('lineas.0.costo', $sugerido)
        ->call('enviar')
        ->assertHasErrors('distribuidora')
        ->set('distribuidora', (string) $this->ajena->id)
        ->call('enviar')
        ->assertHasErrors('distribuidora')
        ->set('distribuidora', (string) $this->dist->id)
        ->set('lineas.0.costo', '-1')
        ->call('enviar')
        ->assertHasErrors('lineas')
        ->assertSee('precio no válido')
        ->set('lineas.0.cantidad', '3')
        ->set('lineas.0.costo', '12.10')
        ->assertSee('36,30')
        ->call('enviar')
        ->assertHasNoErrors();

    $lista = ListaCompartida::query()->sole();
    $pantalla->assertRedirect(route('ventas-distribuidoras.ver', $lista->codigo))->call('enviar');

    expect(ListaCompartida::query()->count())->toBe(1)
        ->and($lista->estado)->toBe(ListaCompartida::PENDIENTE_DISTRIBUIDORA)
        ->and($lista->empresa_distribuidora_id)->toBe($this->dist->id)
        ->and($lista->lineas)->toBe([['clave' => '101', 'nombre' => 'Shampoo Anticaspa', 'cantidad' => '3', 'precio' => '12.10']])
        ->and(lcHuellaSinEfectos())->toBe($huella);
});

test('una cantidad decimal en un producto por unidad no se envía, y Cyclone no puede escribirla al revisar', function () {
    Livewire::actingAs($this->adminDist)->test(Nueva::class)
        ->set('lineas', [lcLinea($this->shampooDist, '2.5')])
        ->call('enviar')
        ->assertHasErrors('lineas')
        ->assertSee('cantidad no válida');
    expect(ListaCompartida::query()->count())->toBe(0);

    $lista = lcEnviarDistribuidora($this, [lcLinea($this->shampooDist, '2')]);
    Livewire::actingAs($this->adminCyclone)->test(Ver::class, ['codigo' => $lista->codigo])
        // La distribuidora no pone precio: se sugiere el mayorista de Cyclone (o el de consumidor).
        ->assertSet('lineas.0.precio', (string) ($this->shampoo->precio_mayorista ?? $this->shampoo->precio_consumidor))
        ->set('lineas.0.cantidad', '1.5')
        ->call('enviar')
        ->assertHasErrors('lineas.0.cantidad');
    expect($lista->refresh()->version)->toBe(1);
});

test('un vendedor no agrega productos a su catálogo: lo que no tiene queda fuera con aviso', function () {
    $vendedor = darExtras(User::factory()->vendedor($this->sucDist)->create(), Permiso::ComprasGestionar);
    $lista = lcEnviarCyclone($this, [lcLinea($this->shampoo, '1', '12.35'), lcLinea($this->esponja, '1', '5.00')]);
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

    expect(fn () => app(EnviarLista::class)->deDistribuidora($this->adminDist, $lineas))->toThrow(ValidationException::class, 'hasta 200');
    expect(app(EnviarLista::class)->deDistribuidora($this->adminDist, array_slice($lineas, 0, 200))->lineas)->toHaveCount(200);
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

test('sin empresa marcada como Cyclone no aparece el menú ni el formulario', function () {
    app(MarcarEmpresaProveedora::class)->desmarcar($this->superadmin, $this->proveedor);

    $this->actingAs($this->adminDist)->get(route('compras.index'))->assertDontSee('data-test="nav-listas-compartidas"', false);
    $this->actingAs($this->adminCyclone)->get(route('pedidos.index'))->assertDontSee('data-test="nav-listas-compartidas"', false);
    $this->actingAs($this->adminDist)->get(route('compras-cyclone.crear'))->assertForbidden();
    // Nueva compra y el editor de pedidos ya no envían listas.
    Livewire::actingAs($this->adminDist)->test(NuevaCompra::class)->assertDontSee('Enviar a Cyclone');
});
