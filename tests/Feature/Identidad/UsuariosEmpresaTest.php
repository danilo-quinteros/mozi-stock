<?php

use App\Enums\TipoCuenta;
use App\Livewire\Empresa\UsuarioFormulario;
use App\Livewire\Empresa\Usuarios;
use App\Models\Auditoria;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('an administrator creates a seller fixed to an active branch', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    $rolVendedor = rolPorDefecto($empresa);

    Livewire::actingAs($admin)->test(UsuarioFormulario::class)
        // El rol Vendedor viene elegido por defecto.
        ->assertSet('tipo', 'usuario')->assertSet('rol_id', (string) $rolVendedor)
        ->set('name', 'Juan Pérez')->set('email', 'JUAN@example.test')
        ->set('sucursal_id', (string) $sucursal->id)
        ->set('password', 'ClaveSegura12345')->set('password_confirmation', 'ClaveSegura12345')
        ->call('guardar')
        ->assertHasNoErrors();

    $vendedor = User::query()->where('email', 'juan@example.test')->sole();
    expect($vendedor->empresa_id)->toBe($empresa->id)
        ->and($vendedor->tipo)->toBe(TipoCuenta::Usuario)
        ->and($vendedor->rol_id)->toBe($rolVendedor)
        ->and($vendedor->caja_id)->toBe($sucursal->cajaPrincipal()->id)
        ->and($vendedor->sucursal_id)->toBe($sucursal->id)
        ->and($vendedor->activo)->toBeTrue()
        ->and($vendedor->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('ClaveSegura12345', $vendedor->password))->toBeTrue();

    $registro = Auditoria::query()->where('accion', 'usuario.creado')->sole();
    expect($registro->usuario_id)->toBe($admin->id)
        ->and($registro->empresa_id)->toBe($empresa->id)
        ->and(json_encode($registro->despues))->not->toContain('ClaveSegura12345');
});

test('a user with a role requires a branch and an administrator never keeps one', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    rolPorDefecto($empresa);

    Livewire::actingAs($admin)->test(UsuarioFormulario::class)
        ->set('name', 'Sin sucursal')->set('email', 'sin@example.test')->set('tipo', 'usuario')
        ->set('password', 'ClaveSegura12345')->set('password_confirmation', 'ClaveSegura12345')
        ->call('guardar')
        ->assertHasErrors(['sucursal_id' => 'required']);

    Livewire::actingAs($admin)->test(UsuarioFormulario::class)
        ->set('name', 'Admin dos')->set('email', 'admin2@example.test')
        ->set('tipo', 'administrador')->set('sucursal_id', (string) $sucursal->id)
        ->set('password', 'ClaveSegura12345')->set('password_confirmation', 'ClaveSegura12345')
        ->call('guardar')
        ->assertHasNoErrors();

    $admin2 = User::query()->where('email', 'admin2@example.test')->sole();
    expect($admin2->sucursal_id)->toBeNull()->and($admin2->rol_id)->toBeNull()->and($admin2->tipo)->toBe(TipoCuenta::Administrador);
});

test('a manipulated request cannot grant the superadmin role', function () {
    [, $admin] = empresaConAdministrador();

    Livewire::actingAs($admin)->test(UsuarioFormulario::class)
        ->set('name', 'Intruso')->set('email', 'intruso@example.test')->set('tipo', 'superadmin')
        ->set('password', 'ClaveSegura12345')->set('password_confirmation', 'ClaveSegura12345')
        ->call('guardar')
        ->assertHasErrors('tipo');

    expect(User::query()->where('tipo', TipoCuenta::Superadmin)->exists())->toBeFalse();
});

test('weak or unconfirmed passwords are rejected', function () {
    [, $admin] = empresaConAdministrador();

    Livewire::actingAs($admin)->test(UsuarioFormulario::class)
        ->set('name', 'Débil')->set('email', 'debil@example.test')->set('tipo', 'administrador')
        ->set('password', 'corta')->set('password_confirmation', 'otra')
        ->call('guardar')
        ->assertHasErrors('password');
});

test('an administrator can neither demote nor deactivate the own account', function () {
    [, $admin] = empresaConAdministrador();

    Livewire::actingAs($admin)->test(UsuarioFormulario::class, ['usuario' => $admin])
        ->set('activo', false)
        ->call('guardar')
        ->assertHasErrors('tipo');

    Livewire::actingAs($admin)->test(UsuarioFormulario::class, ['usuario' => $admin])
        ->set('tipo', 'usuario')
        ->call('guardar')
        ->assertHasErrors();

    expect($admin->refresh()->tipo)->toBe(TipoCuenta::Administrador)->and($admin->activo)->toBeTrue();
});

test('role, branch and status changes are audited without passwords', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $norte = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    $sur = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    $vendedor = User::factory()->vendedor($norte)->create();

    Livewire::actingAs($admin)->test(UsuarioFormulario::class, ['usuario' => $vendedor])
        ->set('sucursal_id', (string) $sur->id)
        ->set('activo', false)
        ->set('password', 'NuevaClave123456')->set('password_confirmation', 'NuevaClave123456')
        ->call('guardar')
        ->assertHasNoErrors();

    $vendedor->refresh();
    $registro = Auditoria::query()->where('accion', 'usuario.actualizado')->sole();

    expect($vendedor->sucursal_id)->toBe($sur->id)
        ->and($vendedor->activo)->toBeFalse()
        ->and(Hash::check('NuevaClave123456', $vendedor->password))->toBeTrue()
        ->and($registro->antes)->toMatchArray(['sucursal_id' => $norte->id, 'activo' => true])
        ->and($registro->despues)->toMatchArray(['sucursal_id' => $sur->id, 'activo' => false, 'password_restablecida' => true])
        ->and(json_encode([$registro->antes, $registro->despues]))->not->toContain('NuevaClave123456');
});

test('the users screen lists only the own company with search', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id, 'nombre' => 'Casa Matriz']);
    // Correos fijos: la búsqueda también mira el correo, y uno aleatorio de Faker puede contener «andrea».
    User::factory()->vendedor($sucursal)->create(['name' => 'Andrea Salazar', 'email' => 'andrea.salazar@ejemplo.test']);
    User::factory()->vendedor($sucursal)->create(['name' => 'Luis Rojas', 'email' => 'luis.rojas@ejemplo.test']);

    Livewire::actingAs($admin)->test(Usuarios::class)
        ->assertSee('Andrea Salazar')->assertSee('Luis Rojas')->assertSee('Casa Matriz')
        ->set('buscar', 'Andrea')
        ->assertSee('Andrea Salazar')->assertDontSee('Luis Rojas');
});

test('creating and editing a user happen on their own page and return to the list where it was left', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    $vendedor = User::factory()->vendedor($sucursal)->create(['name' => 'Andrea Salazar', 'email' => 'andrea.salazar@ejemplo.test']);
    $this->actingAs($admin);

    $this->get(route('usuarios.index', ['q' => 'Andrea']))->assertOk()
        ->assertSee('href="'.route('usuarios.crear').'"', false)
        ->assertSee('href="'.e(route('usuarios.editar', ['usuario' => $vendedor->id, 'q' => 'Andrea'])).'"', false);
    $this->get(route('usuarios.crear'))->assertOk()->assertSee(['Nuevo usuario', 'Datos de acceso', 'Rol y lugar de trabajo', 'Permisos extra'])->assertDontSee('Usuario activo');
    $this->get(route('usuarios.editar', $vendedor))->assertOk()->assertSee('Editar usuario')->assertSee('Usuario activo');

    // Guardar vuelve a la misma búsqueda y página, y el aviso se ve en el listado. Un error no sale de la página.
    Livewire::withQueryParams(['q' => 'Andrea', 'page' => '2'])->test(UsuarioFormulario::class, ['usuario' => $vendedor])
        ->assertSeeHtml('href="'.e(route('usuarios.index', ['q' => 'Andrea', 'page' => 2])).'"')
        ->set('email', $admin->email)->call('guardar')->assertHasErrors('email')->assertNoRedirect()
        ->set('email', 'andrea@ejemplo.test')->call('guardar')->assertHasNoErrors()
        ->assertRedirect(route('usuarios.index', ['q' => 'Andrea', 'page' => 2]));
    $this->get(route('usuarios.index'))->assertOk()->assertSee('Usuario actualizado.');

    // Solo el administrador; los usuarios de otra empresa y los inexistentes no se abren.
    [, $adminB] = empresaConAdministrador();
    $this->get(route('usuarios.editar', $adminB))->assertNotFound();
    $this->get(route('usuarios.editar', 999999))->assertNotFound();
    $this->actingAs($vendedor->refresh());
    $this->get(route('usuarios.crear'))->assertForbidden();
    $this->get(route('usuarios.editar', $vendedor))->assertForbidden();
});
