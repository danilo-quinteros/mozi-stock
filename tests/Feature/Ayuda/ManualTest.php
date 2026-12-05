<?php

use App\Domain\Tenancy\CapacidadesEmpresa;
use App\Models\Sucursal;
use App\Models\User;
use App\Support\Ayuda\Manual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

function activarCapacidad(int $empresaId, string $capacidad): void
{
    DB::table('empresa_capacidades')->insert(['empresa_id' => $empresaId, 'capacidad' => $capacidad, 'activa' => true, 'created_at' => now(), 'updated_at' => now()]);
    app(CapacidadesEmpresa::class)->olvidar($empresaId);
}

test('el centro de ayuda exige iniciar sesión', function () {
    $this->get(route('ayuda'))->assertRedirect(route('login'));
    $this->get(route('ayuda.tema', 'primeros-pasos'))->assertRedirect(route('login'));
});

test('cada tema del índice tiene su vista y sus rutas existen', function () {
    $slugs = array_column(Manual::temas(), 'slug');

    expect($slugs)->toHaveCount(count(array_unique($slugs)));

    foreach (Manual::temas() as $tema) {
        expect(View::exists('ayuda.temas.'.$tema['slug']))->toBeTrue("Falta la vista del tema {$tema['slug']}")
            ->and(array_key_exists($tema['grupo'], Manual::GRUPOS))->toBeTrue();

        foreach ($tema['rutas'] as $ruta) {
            expect(Route::has($ruta))->toBeTrue("La ruta {$ruta} del tema {$tema['slug']} no existe");
        }
    }
});

test('ninguna carpeta pública tapa la ruta del manual', function () {
    // Apache y php -S sirven una carpeta real antes que la ruta de Laravel: public/ayuda dejaría /ayuda en 404 o 403.
    expect(is_dir(public_path('ayuda')))->toBeFalse()
        ->and(Route::has('manual'))->toBeFalse();
});

test('el administrador abre el índice y todos los temas de su empresa', function () {
    config(['mozistock.deployment_mode' => 'saas']);
    [$empresa, $admin] = empresaConAdministrador();
    foreach (['variantes', 'lotes_vencimientos', 'despachos', 'produccion'] as $capacidad) {
        activarCapacidad($empresa->id, $capacidad);
    }
    $this->actingAs($admin);

    $this->get(route('ayuda'))->assertOk()->assertSee('Centro de ayuda')->assertSee('Ventas a crédito y abonos');

    foreach (Manual::visibles($admin) as $tema) {
        $this->get(route('ayuda.tema', $tema['slug']))->assertOk()->assertSee($tema['titulo']);
    }
});

test('un tema de una función que la empresa no tiene no existe para ella', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    $this->get(route('ayuda.tema', 'despachos'))->assertNotFound();
    $this->get(route('ayuda.tema', 'ordenes-de-produccion'))->assertNotFound();
    $this->get(route('ayuda.tema', 'no-existe'))->assertNotFound();
    $this->get(route('ayuda'))->assertOk()->assertDontSee('Órdenes de producción');
    // El enlace a un tema ausente queda como texto.
    $this->get(route('ayuda.tema', 'mi-empresa'))->assertOk()->assertDontSee(route('ayuda.tema', 'despachos'));

    activarCapacidad($empresa->id, 'despachos');
    $this->get(route('ayuda.tema', 'despachos'))->assertOk();
});

test('el tema de suscripción solo existe en el modo SaaS', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    config(['mozistock.deployment_mode' => 'standalone']);
    $this->get(route('ayuda.tema', 'suscripcion'))->assertNotFound();

    config(['mozistock.deployment_mode' => 'saas']);
    $this->get(route('ayuda.tema', 'suscripcion'))->assertOk();
});

test('el botón de ayuda de la barra superior abre el tema de la pantalla en otra pestaña', function () {
    [$empresa, $admin] = empresaConAdministrador();
    guiaTerminada($empresa);
    $this->actingAs($admin);

    $this->get(route('pedidos.index'))->assertOk()
        ->assertSee('href="'.route('ayuda.tema', 'pedidos-y-ventas').'" target="_blank"', false);
    $this->get(route('productos.index'))->assertOk()->assertSee(route('ayuda.tema', 'productos'), false);
    $this->get(route('dashboard'))->assertOk()->assertSee(route('ayuda.tema', 'resumen'), false);
    // El menú lateral lleva siempre al centro de ayuda, también en otra pestaña.
    $this->get(route('clientes.index'))->assertOk()
        ->assertSee('href="'.route('ayuda').'" target="_blank"', false)
        ->assertSee('data-test="menu-ayuda"', false);

    expect(Manual::slugParaRuta($admin, 'creditos.historial'))->toBe('ventas-a-credito')
        ->and(Manual::slugParaRuta($admin, 'caja'))->toBe('caja-y-arqueo')
        ->and(Manual::slugParaRuta($admin, 'pedidos.index', 'despachos'))->toBe('pedidos-y-ventas')
        ->and(Manual::slugParaRuta($admin, 'ruta.desconocida'))->toBeNull();

    activarCapacidad($empresa->id, 'despachos');
    expect(Manual::slugParaRuta($admin, 'pedidos.index', 'despachos'))->toBe('despachos');
});

test('«Abrir esta pantalla» solo aparece si el usuario puede abrirla', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
    rolPorDefecto($empresa);
    $vendedor = User::factory()->vendedor($sucursal)->create();

    $this->actingAs($admin)->get(route('ayuda.tema', 'usuarios-y-roles'))->assertSee('Abrir esta pantalla')->assertSee(route('usuarios.index'), false);

    $this->actingAs($vendedor);
    $this->get(route('ayuda.tema', 'usuarios-y-roles'))->assertOk()->assertDontSee('Abrir esta pantalla');
    // Sin el permiso compras.gestionar tampoco lleva a Compras.
    $this->get(route('ayuda.tema', 'compras'))->assertOk()->assertDontSee('Abrir esta pantalla');
    $this->get(route('ayuda.tema', 'pedidos-y-ventas'))->assertOk()->assertSee(route('pedidos.index'), false);
    expect(Manual::slugParaRuta($vendedor, 'caja'))->toBe('mi-caja');
});

test('la guía de inicio de una empresa nueva enlaza los primeros pasos del manual', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    $this->get(route('dashboard'))->assertOk()
        ->assertSee('href="'.route('ayuda.tema', 'primeros-pasos').'" target="_blank"', false);
});

test('el centro de ayuda tiene su propio marco y no el del sistema', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    $this->get(route('ayuda.tema', 'ventas-a-credito'))->assertOk()
        ->assertSee('data-test="ayuda-volver"', false)
        ->assertSee('En esta página')
        ->assertDontSee('class="sidebar', false)
        ->assertDontSee('caja-topbar', false);
});

test('MoziStudios ve el manual completo sin enlaces a pantallas de empresa', function () {
    $superadmin = User::factory()->superadmin()->create();
    $this->actingAs($superadmin);

    $this->get(route('ayuda.tema', 'ordenes-de-produccion'))->assertOk()->assertDontSee('Abrir esta pantalla');
});
