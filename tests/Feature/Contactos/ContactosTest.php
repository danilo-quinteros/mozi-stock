<?php

use App\Domain\Compras\Actions\GuardarProveedor;
use App\Domain\Identidad\PermisosUsuario;
use App\Domain\Ventas\Actions\GuardarCliente;
use App\Enums\CategoriaCliente;
use App\Enums\Permiso;
use App\Livewire\Contactos\ClienteFicha;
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
    Livewire::test(Clientes::class)->call('nuevoCliente')
        ->set('clienteNombre', 'María Rodríguez')->set('clienteDocumento', '7788990')
        ->set('clienteTelefono', '712 33445')->set('clienteCorreo', 'Maria@Email.test')
        ->call('crearCliente')->assertHasNoErrors()->assertSee('María Rodríguez')->assertSee('maria@email.test');

    Livewire::test(Clientes::class)->call('nuevoCliente')
        ->set('clienteNombre', 'Otra María')->set('clienteDocumento', '7788990')
        ->call('crearCliente')->assertHasErrors('clienteDocumento');
    Livewire::test(Clientes::class)->call('nuevoCliente')
        ->set('clienteNombre', 'Sin correo válido')->set('clienteCorreo', 'no-es-correo')
        ->call('crearCliente')->assertHasErrors('clienteCorreo');

    $cliente = Cliente::query()->sole();
    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('editar')
        ->set('clienteTelefono', '700 00000')->call('guardar')->assertHasNoErrors();
    expect($cliente->refresh()->telefono)->toBe('700 00000');

    // El vendedor no activa ni desactiva clientes.
    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->assertDontSee('Desactivar')
        ->call('cambiarEstado')->assertForbidden();

    // T01: otra empresa puede registrar el mismo CI/NIT.
    [$empresaB, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    Livewire::test(Clientes::class)->call('nuevoCliente')
        ->set('clienteNombre', 'María de B')->set('clienteDocumento', '7788990')
        ->call('crearCliente')->assertHasNoErrors();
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

    Livewire::test(Clientes::class)->call('nuevoCliente')
        ->set('clienteNombre', 'Lavadero El Gato')->set('clienteDireccion', '  '.$mapa.'  ')
        ->call('crearCliente')->assertHasNoErrors();
    $cliente = Cliente::query()->sole();
    expect($cliente->direccion)->toBe($mapa);
    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSee($mapa);

    // Actualizar sin enviar la dirección (otras pantallas) no la borra; el formulario sí puede vaciarla.
    app(GuardarCliente::class)->actualizar($this->admin, $cliente, ['nombre' => 'Lavadero El Gato SRL']);
    expect($cliente->refresh()->direccion)->toBe($mapa);

    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('editar')
        ->assertSet('clienteDireccion', $mapa)
        ->set('clienteDireccion', str_repeat('a', 301))->call('guardar')->assertHasErrors('clienteDireccion');
    expect($cliente->refresh()->direccion)->toBe($mapa);

    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('editar')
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

    foreach ([Clientes::class, Editor::class, Pos::class] as $n => $pantalla) {
        Livewire::test($pantalla)->call('nuevoCliente')
            ->assertSeeHtml('data-test="mas-datos-cliente"')
            ->assertSee(['Socio comercial', 'Distribuidor', 'Mayorista', 'Empresarial / Negocios', 'Consumidor final', 'Ciudad', 'Municipio', 'Zona', 'Dirección'])
            ->set('clienteNombre', 'Cliente '.$n)->set('clienteCategoria', 'distribuidor')
            ->set('clienteCiudad', ' La Paz ')->set('clienteMunicipio', 'El Alto')->set('clienteZona', 'Villa Adela')
            ->set('clienteDireccion', 'Av. Bolivia 123')
            ->call('crearCliente')->assertHasNoErrors()
            // El siguiente registro empieza vacío.
            ->call('nuevoCliente')->assertSet('clienteCategoria', '')->assertSet('clienteZona', '');

        $cliente = Cliente::query()->where('nombre', 'Cliente '.$n)->sole();
        expect($cliente->categoria)->toBe(CategoriaCliente::Distribuidor)
            ->and($cliente->ubicacion())->toBe('La Paz, El Alto, Villa Adela')
            ->and($cliente->direccion)->toBe('Av. Bolivia 123')
            ->and($cliente->empresa_id)->toBe($this->empresa->id);
    }

    $this->get(route('clientes.ver', $cliente))->assertOk()->assertSee('Distribuidor · La Paz, El Alto, Villa Adela · Av. Bolivia 123');
    Livewire::test(Clientes::class)->assertSee('Distribuidor');
    expect($this->get(route('clientes.exportar'))->streamedContent())->toContain('Distribuidor;"La Paz";"El Alto";"Villa Adela";"Av. Bolivia 123"');
});

test('the category and location are optional, validated on the server and kept when they are not sent', function () {
    Livewire::test(Clientes::class)->call('nuevoCliente')->set('clienteNombre', 'Solo nombre')->call('crearCliente')->assertHasNoErrors();
    $cliente = Cliente::query()->sole();
    expect($cliente->categoria)->toBeNull()->and($cliente->ubicacion())->toBeNull();

    foreach (['clienteCategoria' => 'inventada', 'clienteCiudad' => str_repeat('a', 101), 'clienteMunicipio' => str_repeat('a', 101), 'clienteZona' => str_repeat('a', 121)] as $campo => $valor) {
        Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('editar')->set($campo, $valor)->call('guardar')->assertHasErrors($campo);
    }
    expect($cliente->refresh()->categoria)->toBeNull()->and($cliente->ciudad)->toBeNull();

    Livewire::test(Clientes::class)->call('editarCliente', $cliente->id)
        ->set('clienteCategoria', 'socio_comercial')->set('clienteCiudad', 'Cochabamba')->set('clienteMunicipio', 'Cochabamba')
        ->call('actualizarCliente')->assertHasNoErrors();
    app(GuardarCliente::class)->actualizar($this->admin, $cliente->refresh(), ['nombre' => 'Otro nombre']);
    expect($cliente->refresh()->categoria)->toBe(CategoriaCliente::SocioComercial)
        ->and($cliente->ubicacion())->toBe('Cochabamba');

    // Al editar se ven sus datos, y se pueden quitar.
    Livewire::test(ClienteFicha::class, ['cliente' => $cliente])->call('editar')
        ->assertSet('clienteCategoria', 'socio_comercial')->assertSet('clienteCiudad', 'Cochabamba')
        ->set('clienteCategoria', '')->call('guardar')->assertHasNoErrors();
    expect($cliente->refresh()->categoria)->toBeNull()->and($cliente->ciudad)->toBe('Cochabamba');
});

test('the directory shows the edit button only to whoever can edit clients', function () {
    $cliente = new Cliente(['nombre' => 'Carlos Mendoza']);
    $cliente->save();
    $boton = 'wire:click="editarCliente('.$cliente->id.')"';

    foreach ([$this->admin, $this->vendedor] as $usuario) {
        $this->actingAs($usuario);
        Livewire::test(Clientes::class)->assertSeeHtml($boton)
            ->call('editarCliente', $cliente->id)->assertSet('clienteNombre', 'Carlos Mendoza')
            ->set('clienteTelefono', '700 11122')->call('actualizarCliente')->assertHasNoErrors()->assertSee('700 11122');
    }

    // Sin el permiso no hay botón, y pedirlo a mano se rechaza.
    DB::table('rol_permisos')->where('rol_id', $this->vendedor->rol_id)->where('permiso', Permiso::ClientesGestionar->value)->delete();
    app(PermisosUsuario::class)->olvidar($this->vendedor->id);
    Livewire::test(Clientes::class)->assertSee('Carlos Mendoza')->assertDontSeeHtml($boton)
        ->call('editarCliente', $cliente->id)->assertForbidden();

    // Tampoco se edita el cliente de otra empresa.
    [, $adminB] = empresaConAdministrador();
    $this->actingAs($adminB);
    Livewire::test(Clientes::class)->assertDontSee('Carlos Mendoza')->call('editarCliente', $cliente->id)->assertNotFound();
});
