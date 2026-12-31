<?php

use App\Domain\Compras\Actions\GuardarProveedor;
use App\Domain\Identidad\PermisosUsuario;
use App\Domain\Ventas\Actions\GuardarCliente;
use App\Enums\CategoriaCliente;
use App\Enums\Permiso;
use App\Livewire\Contactos\ClienteFicha;
use App\Livewire\Contactos\ClienteFormulario;
use App\Livewire\Contactos\Clientes;
use App\Livewire\Contactos\Proveedores;
use App\Livewire\Pedidos\Editor;
use App\Livewire\Ventas\Pos;
use App\Models\Cliente;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Clientes y proveedores (§ 3.10). Decisión del propietario (23/10/2026): clientes para todos
 * los usuarios de la empresa (activar/desactivar solo administrador); proveedores solo
 * administradores. Datos privados de cada empresa (T01–T03).
 */

beforeEach(function () {
    [$this->empresa, $this->admin] = empresaConAdministrador();
    $this->matriz = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Casa Matriz']);
    $this->norte = Sucursal::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Sucursal Norte']);
    $this->producto = productoDe($this->empresa, ['precio_consumidor' => '20.00']);
    $this->vendedor = User::factory()->vendedor($this->matriz)->create();
    $this->actingAs($this->admin);
    cargarStock($this->admin, $this->matriz, $this->producto, '20');
    cargarStock($this->admin, $this->norte, $this->producto, '20');
});

test('anyone in the company registers and edits clients; the document is unique per company only', function () {
    $this->actingAs($this->vendedor);
    Livewire::test(ClienteFormulario::class)
        ->set('clienteNombre', 'María Rodríguez')->set('clienteDocumento', '7788990')
        ->set('clienteTelefono', '712 33445')->set('clienteCorreo', 'Maria@Email.test')
        ->call('guardar')->assertHasNoErrors()->assertRedirect(route('clientes.index'));
    $this->get(route('clientes.index'))->assertOk()->assertSee('Cliente María Rodríguez registrado.')->assertSee('maria@email.test');

    Livewire::test(ClienteFormulario::class)
        ->set('clienteNombre', 'Otra María')->set('clienteDocumento', '7788990')
        ->call('guardar')->assertHasErrors('clienteDocumento');
    Livewire::test(ClienteFormulario::class)
        ->set('clienteNombre', 'Sin correo válido')->set('clienteCorreo', 'no-es-correo')
        ->call('guardar')->assertHasErrors('clienteCorreo');

    $cliente = Cliente::query()->sole();
    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])
        ->set('clienteTelefono', '700 00000')->call('guardar')->assertHasNoErrors();
    expect($cliente->refresh()->telefono)->toBe('700 00000');

    // El vendedor no activa ni desactiva clientes.
    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->assertDontSee('Desactivar')
        ->call('cambiarEstado')->assertForbidden();

    // T01: otra empresa puede registrar el mismo CI/NIT.
    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    Livewire::test(ClienteFormulario::class)
        ->set('clienteNombre', 'María de B')->set('clienteDocumento', '7788990')
        ->call('guardar')->assertHasNoErrors();
});

test('a deactivated client keeps its history and disappears from new orders', function () {
    $cliente = new Cliente(['nombre' => 'Comercial López', 'documento' => '1020304']);
    $cliente->save();

    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('cambiarEstado')->assertSee('Inactivo');

    expect($cliente->refresh()->activo)->toBeFalse();
    Livewire::test(Editor::class)->set('buscarCliente', 'López')->assertDontSee('Comercial López');
});

test('the client file shows sales and credit, and a seller only sees their own branch', function () {
    $cliente = new Cliente(['nombre' => 'Carlos Mendoza', 'documento' => '4455667']);
    $cliente->save();
    $matriz = confirmarVenta($this->admin, crearPedido($this->admin, $this->matriz, [['producto_id' => $this->producto->id, 'cantidad' => '10']],
        ['cliente_id' => $cliente->id]), ['metodo' => 'efectivo', 'en_cuotas' => true, 'cuota_inicial' => '50']);
    $norte = confirmarVenta($this->admin, crearPedido($this->admin, $this->norte, [['producto_id' => $this->producto->id, 'cantidad' => '1']],
        ['cliente_id' => $cliente->id]), ['metodo' => 'efectivo']);

    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])
        ->assertSee($matriz->codigo())->assertSee($norte->codigo())
        ->assertSee('Bs 220,00')   // valor vendido
        ->assertSee('Bs 70,00')    // cobrado: 50 + 20
        ->assertSee('Bs 150,00');  // saldo
    Livewire::test(Clientes::class)->assertSee('2 ventas');

    $this->actingAs($this->vendedor);
    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])
        ->assertSee($matriz->codigo())->assertDontSee($norte->codigo())->assertSee('Bs 200,00');
    Livewire::test(Clientes::class)->assertSee('1 venta');
    expect($this->get(route('clientes.exportar'))->streamedContent())->toContain('"Carlos Mendoza";4455667;;;1;Activo;;;;;');
});

test('T02 and T03 clients of another company are never visible', function () {
    $cliente = new Cliente(['nombre' => 'Cliente Secreto A']);
    $cliente->save();

    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);

    $this->get(route('clientes.ver', $cliente))->assertNotFound();
    Livewire::test(Clientes::class)->assertDontSee('Cliente Secreto A');
    expect($this->get(route('clientes.exportar'))->streamedContent())->not->toContain('Cliente Secreto A');
});

test('suppliers are admin only, unique per company and isolated', function () {
    $accion = app(GuardarProveedor::class);

    Livewire::test(Proveedores::class)->call('nuevoProveedor')
        ->set('nombre', 'Distribuidora Oriente')->set('documento', '1029384756')->set('ciudad', 'Santa Cruz')
        ->call('crearProveedor')->assertHasNoErrors()->assertSee('Distribuidora Oriente')->assertSee('Santa Cruz');

    expect(fn () => $accion->crear($this->admin, ['nombre' => 'Copia', 'documento' => '1029384756']))->toThrow(ValidationException::class);

    $proveedor = Proveedor::query()->sole();
    $this->get(route('proveedores.ver', $proveedor))->assertOk()->assertSee('Distribuidora Oriente');
    expect($this->get(route('proveedores.exportar'))->streamedContent())->toContain('"Distribuidora Oriente";1029384756;"Santa Cruz"');

    $this->actingAs($this->vendedor);
    expect(fn () => $accion->crear($this->vendedor, ['nombre' => 'No permitido']))->toThrow(AuthorizationException::class);
    $this->get(route('proveedores.ver', $proveedor))->assertForbidden();

    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    $this->get(route('proveedores.ver', $proveedor))->assertNotFound();
    Livewire::test(Proveedores::class)->assertDontSee('Distribuidora Oriente');
    expect($accion->crear($adminB, ['nombre' => 'Distribuidora Oriente', 'documento' => '1029384756'])->empresa_id)->toBe($empresaB->id);
});

test('las exportaciones CSV se limitan a 30 por minuto por usuario, sin afectar a otro usuario', function () {
    $this->actingAs($this->admin);

    foreach (range(1, 30) as $intento) {
        $this->get(route('clientes.exportar'))->assertOk();
    }

    $this->get(route('clientes.exportar'))->assertStatus(429);
    // El límite es compartido entre exportaciones del mismo usuario.
    $this->get(route('proveedores.exportar'))->assertStatus(429);

    $otro = User::factory()->administrador($this->empresa)->create();
    $this->actingAs($otro)->get(route('clientes.exportar'))->assertOk();
});

test('clients and suppliers keep an optional address that the quick forms never erase', function () {
    $mapa = 'https://www.google.com/maps/place/'.str_repeat('x', 250);

    Livewire::test(ClienteFormulario::class)
        ->set('clienteNombre', 'Lavadero El Gato')->set('clienteDireccion', '  '.$mapa.'  ')
        ->call('guardar')->assertHasNoErrors();
    $cliente = Cliente::query()->sole();
    expect($cliente->direccion)->toBe($mapa);
    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSee($mapa);

    // Actualizar sin enviar la dirección (otras pantallas) no la borra; el formulario sí puede vaciarla.
    app(GuardarCliente::class)->actualizar($this->admin, $cliente, ['nombre' => 'Lavadero El Gato SRL']);
    expect($cliente->refresh()->direccion)->toBe($mapa);

    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])
        ->assertSet('clienteDireccion', $mapa)
        ->set('clienteDireccion', str_repeat('a', 301))->call('guardar')->assertHasErrors('clienteDireccion');
    expect($cliente->refresh()->direccion)->toBe($mapa);

    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])
        ->set('clienteDireccion', '')->call('guardar')->assertHasNoErrors();
    expect($cliente->refresh()->direccion)->toBeNull();

    Livewire::test(Proveedores::class)->call('nuevoProveedor')
        ->set('nombre', 'Maprial')->set('direccion', 'Parque Industrial, manzana 4')
        ->call('crearProveedor')->assertHasNoErrors();
    $proveedor = Proveedor::query()->sole();
    expect($proveedor->direccion)->toBe('Parque Industrial, manzana 4');
    $this->get(route('proveedores.ver', $proveedor))->assertOk()->assertSee('Parque Industrial, manzana 4');

    app(GuardarProveedor::class)->actualizar($this->admin, $proveedor, ['nombre' => 'Maprial SRL', 'ciudad' => 'Santa Cruz']);
    expect($proveedor->refresh()->direccion)->toBe('Parque Industrial, manzana 4');
    expect(fn () => app(GuardarProveedor::class)->actualizar($this->admin, $proveedor, ['nombre' => 'Maprial', 'direccion' => str_repeat('a', 301)]))
        ->toThrow(ValidationException::class);
});

test('the three client forms register the optional category and location', function () {
    $this->actingAs($this->vendedor);

    // Página propia (a la vista) y alta rápida en Pedidos y POS (plegado).
    foreach ([ClienteFormulario::class, Editor::class, Pos::class] as $n => $pantalla) {
        $enPagina = $pantalla === ClienteFormulario::class;
        $prueba = Livewire::test($pantalla);

        if (! $enPagina) {
            $prueba->call('nuevoCliente')->assertSeeHtml('data-test="mas-datos-cliente"');
        }

        $prueba
            ->assertSee(['Socio comercial', 'Distribuidor', 'Mayorista', 'Empresarial / Negocios', 'Consumidor final', 'Ciudad', 'Municipio', 'Zona', 'Dirección'])
            ->set('clienteNombre', 'Cliente '.$n)->set('clienteCategoria', 'distribuidor')
            ->set('clienteCiudad', ' La Paz ')->set('clienteMunicipio', 'El Alto')->set('clienteZona', 'Villa Adela')
            ->set('clienteDireccion', 'Av. Bolivia 123')
            ->call($enPagina ? 'guardar' : 'crearCliente')->assertHasNoErrors();

        if (! $enPagina) {
            // El siguiente registro empieza vacío.
            $prueba->call('nuevoCliente')->assertSet('clienteCategoria', '')->assertSet('clienteZona', '');
        }

        $cliente = Cliente::query()->where('nombre', 'Cliente '.$n)->sole();
        expect($cliente->categoria)->toBe(CategoriaCliente::Distribuidor)
            ->and([$cliente->ciudad, $cliente->municipio, $cliente->zona])->toBe(['La Paz', 'El Alto', 'Villa Adela'])
            ->and($cliente->direccion)->toBe('Av. Bolivia 123')
            ->and($cliente->empresa_id)->toBe($this->empresa->id);
    }

    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSeeInOrder(['Datos del cliente', 'Distribuidor', 'La Paz', 'El Alto', 'Villa Adela', 'Av. Bolivia 123', 'Historial de ventas']);
    Livewire::test(Clientes::class)->assertSee('Distribuidor');
    expect($this->get(route('clientes.exportar'))->streamedContent())->toContain('Distribuidor;"La Paz";"El Alto";"Villa Adela";"Av. Bolivia 123"');
});

test('the category and location are optional, validated on the server and kept when they are not sent', function () {
    Livewire::test(ClienteFormulario::class)->set('clienteNombre', 'Solo nombre')->call('guardar')->assertHasNoErrors();
    $cliente = Cliente::query()->sole();
    expect($cliente->categoria)->toBeNull()->and($cliente->ciudad)->toBeNull();

    foreach (['clienteCategoria' => 'inventada', 'clienteCiudad' => str_repeat('a', 101), 'clienteMunicipio' => str_repeat('a', 101), 'clienteZona' => str_repeat('a', 121)] as $campo => $valor) {
        Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])->set($campo, $valor)->call('guardar')->assertHasErrors($campo);
    }
    expect($cliente->refresh()->categoria)->toBeNull()->and($cliente->ciudad)->toBeNull();

    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])
        ->set('clienteCategoria', 'socio_comercial')->set('clienteCiudad', 'Cochabamba')->set('clienteMunicipio', 'Cochabamba')
        ->call('guardar')->assertHasNoErrors();
    app(GuardarCliente::class)->actualizar($this->admin, $cliente->refresh(), ['nombre' => 'Otro nombre']);
    expect($cliente->refresh()->categoria)->toBe(CategoriaCliente::SocioComercial)
        ->and($cliente->municipio)->toBe('Cochabamba');

    // Al editar se ven sus datos, y se pueden quitar.
    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])
        ->assertSet('clienteCategoria', 'socio_comercial')->assertSet('clienteCiudad', 'Cochabamba')
        ->set('clienteCategoria', '')->call('guardar')->assertHasNoErrors();
    expect($cliente->refresh()->categoria)->toBeNull()->and($cliente->ciudad)->toBe('Cochabamba');
});

test('clients are created and edited on their own page, only by whoever can edit them', function () {
    $cliente = new Cliente(['nombre' => 'Carlos Mendoza']);
    $cliente->save();

    foreach ([$this->admin, $this->vendedor] as $usuario) {
        $this->actingAs($usuario);
        $this->get(route('clientes.index', ['q' => 'Carlos']))->assertOk()
            ->assertSee('href="'.route('clientes.crear').'"', false)
            ->assertSee('href="'.e(route('clientes.editar', ['cliente' => $cliente->id, 'q' => 'Carlos'])).'"', false);
        $this->get(route('clientes.crear'))->assertOk()->assertSee(['Nuevo cliente', 'Categoría y ubicación']);
        $this->get(route('clientes.editar', $cliente))->assertOk()->assertSee('Editar cliente');
    }

    // Guardar o cancelar vuelve a donde se estaba: el directorio con su búsqueda y página, o la ficha.
    Livewire::withQueryParams(['q' => 'Carlos', 'page' => '3'])->test(ClienteFormulario::class, ['cliente' => $cliente])
        ->assertSet('clienteNombre', 'Carlos Mendoza')
        ->assertSeeHtml('href="'.e(route('clientes.index', ['q' => 'Carlos', 'page' => 3])).'"')
        ->set('clienteNombre', ' ')->call('guardar')->assertHasErrors('clienteNombre')->assertNoRedirect()
        ->set('clienteNombre', 'Carlos Mendoza')->set('clienteTelefono', '700 11122')->call('guardar')->assertHasNoErrors()
        ->assertRedirect(route('clientes.index', ['q' => 'Carlos', 'page' => 3]));
    Livewire::withQueryParams(['desde' => 'ficha'])->test(ClienteFormulario::class, ['cliente' => $cliente])
        ->set('clienteTelefono', '700 33344')->call('guardar')->assertRedirect(route('clientes.ver', $cliente));
    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSee('Datos de Carlos Mendoza actualizados.')->assertSee('700 33344')
        ->assertSee('href="'.e(route('clientes.editar', ['cliente' => $cliente, 'desde' => 'ficha'])).'"', false);

    // Un segundo envío antes de salir de la página no registra el cliente dos veces.
    Livewire::withQueryParams([])->test(ClienteFormulario::class)->set('clienteNombre', 'Doble clic')->call('guardar')->call('guardar')->assertHasNoErrors();
    expect(Cliente::query()->where('nombre', 'Doble clic')->count())->toBe(1);

    // Sin el permiso no hay botones ni páginas.
    DB::table('rol_permisos')->where('rol_id', $this->vendedor->rol_id)->where('permiso', Permiso::ClientesGestionar->value)->delete();
    app(PermisosUsuario::class)->olvidar($this->vendedor->id);
    $this->get(route('clientes.index'))->assertOk()->assertSee('Carlos Mendoza')->assertDontSee(route('clientes.crear'))->assertDontSee(route('clientes.editar', $cliente));
    $this->get(route('clientes.crear'))->assertForbidden();
    $this->get(route('clientes.editar', $cliente))->assertForbidden();
    Livewire::test(ClienteFormulario::class, ['cliente' => $cliente])->assertForbidden();

    // Tampoco se abre el cliente de otra empresa.
    [, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB)->get(route('clientes.editar', $cliente))->assertNotFound();
});

test('the client page shows every detail, says what is missing and only links what can be opened', function () {
    $cliente = app(GuardarCliente::class)->crear($this->admin, [
        'nombre' => 'Lavandería Burbuja', 'documento' => '1029384756', 'telefono' => '+591 712 33445', 'correo' => 'compras@burbuja.test',
        'categoria' => 'mayorista', 'ciudad' => 'La Paz', 'municipio' => 'El Alto', 'zona' => 'Villa Adela', 'direccion' => 'https://maps.app.goo.gl/abc?x=1&y=2',
    ]);

    $this->actingAs($this->vendedor)->get(route('clientes.ver', $cliente))->assertOk()
        ->assertSeeInOrder(['Datos del cliente', '1029384756', '+591 712 33445', 'compras@burbuja.test', 'Mayorista', 'La Paz', 'El Alto', 'Villa Adela', 'Abrir ubicación'])
        ->assertSee('Registrado el '.now(config('mozistock.business_timezone'))->format('d/m/Y'))
        ->assertSee('href="tel:+59171233445"', false)->assertSee('href="mailto:compras@burbuja.test"', false)
        ->assertSee('href="https://maps.app.goo.gl/abc?x=1&amp;y=2" target="_blank" rel="noopener noreferrer"', false)
        ->assertDontSee('Sin registrar');

    // Varios números o una dirección que no es un enlace web quedan como texto, sin nada que tocar.
    app(GuardarCliente::class)->actualizar($this->admin, $cliente, ['nombre' => 'Lavandería Burbuja', 'telefono' => '71233445 / 2-211100', 'direccion' => 'javascript:alert(1)']);
    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSee('71233445 / 2-211100')->assertSee('javascript:alert(1)')
        ->assertDontSee('href="tel:', false)->assertDontSee('href="javascript:', false);

    // Un cliente con solo el nombre muestra los ocho datos por completar.
    $minimo = app(GuardarCliente::class)->crear($this->admin, ['nombre' => 'Solo nombre']);
    $html = (string) $this->get(route('clientes.ver', $minimo))->assertOk()->getContent();
    expect(substr_count($html, 'Sin registrar'))->toBe(8);
});
