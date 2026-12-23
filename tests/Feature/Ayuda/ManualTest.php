<?php

use App\Domain\Tenancy\CapacidadesEmpresa;
use App\Models\Sucursal;
use App\Models\User;
use App\Support\Ayuda\Manual;
use App\Support\Ayuda\Videos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

function activarCapacidad(int $empresaId, string $capacidad): void
{
    DB::table('empresa_capacidades')->insert(['empresa_id' => $empresaId, 'capacidad' => $capacidad, 'activa' => true, 'created_at' => now(), 'updated_at' => now()]);
    app(CapacidadesEmpresa::class)->olvidar($empresaId);
}

test('el centro de ayuda es público: sin sesión se ve completo y ofrece iniciar sesión', function () {
    $this->assertGuest();

    $this->get(route('ayuda'))->assertOk()
        ->assertSee('data-test="ayuda-entrar"', false)
        ->assertSee('href="'.route('login').'"', false)
        ->assertDontSee('data-test="ayuda-volver"', false)
        ->assertDontSee('Volver al sistema');

    // Manual completo: también los temas de capacidades (sin empresa no se filtran) y los enlaces entre temas.
    $this->get(route('ayuda.tema', 'despachos'))->assertOk()->assertSee('data-test="ayuda-entrar"', false);
    $this->get(route('ayuda.tema', 'primeros-pasos'))->assertOk()
        ->assertDontSee('Abrir esta pantalla')
        ->assertSee('class="link ayuda-enlace"', false);
    $this->get(route('ayuda.tema', 'no-existe'))->assertNotFound();
    // El resto del sistema sigue exigiendo sesión.
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('con sesión el centro de ayuda muestra «Volver al sistema» y no «Iniciar sesión»', function () {
    [, $admin] = empresaConAdministrador();

    $this->actingAs($admin)->get(route('ayuda'))->assertOk()
        ->assertSee('data-test="ayuda-volver"', false)
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertDontSee('data-test="ayuda-entrar"', false);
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

test('el tema Servicios solo existe con la función Servicios y lleva a la pantalla', function () {
    [$empresa, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    $this->get(route('ayuda.tema', 'servicios'))->assertNotFound();
    $this->get(route('ayuda'))->assertOk()->assertDontSee(route('ayuda.tema', 'servicios'));

    activarCapacidad($empresa->id, 'servicios');
    $this->get(route('ayuda.tema', 'servicios'))->assertOk()
        ->assertSee('Nuevo servicio')
        ->assertSee('href="'.route('servicios.index').'"', false);
    $this->get(route('ayuda'))->assertOk()->assertSee(route('ayuda.tema', 'servicios'));
    expect(Manual::slugParaRuta($admin, 'servicios.crear'))->toBe('servicios');

    // Sin sesión se ve, como todo el manual.
    auth()->logout();
    $this->get(route('ayuda.tema', 'servicios'))->assertOk()->assertDontSee('Abrir esta pantalla');
});

test('el tema de suscripción solo existe en el modo SaaS', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin);

    config(['mozistock.deployment_mode' => 'standalone']);
    $this->get(route('ayuda.tema', 'suscripcion'))->assertNotFound();

    config(['mozistock.deployment_mode' => 'saas']);
    $this->get(route('ayuda.tema', 'suscripcion'))->assertOk();
});

test('el botón de ayuda de la barra superior abre el inicio del manual en otra pestaña', function () {
    [$empresa, $admin] = empresaConAdministrador();
    guiaTerminada($empresa);
    $this->actingAs($admin);

    // En cualquier pantalla lleva a /ayuda, no al tema de esa pantalla.
    $boton = 'class="top-icon ayuda-boton" href="'.route('ayuda').'" target="_blank"';
    foreach (['pedidos.index', 'productos.index', 'dashboard'] as $ruta) {
        $this->get(route($ruta))->assertOk()->assertSee($boton, false);
    }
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

test('el video de un tema se muestra con su portada y duración solo si el archivo existe', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin)->withoutVite();
    $publica = sys_get_temp_dir().'/mozistock-videos-'.uniqid();
    mkdir($publica.'/manual/videos', 0777, true);
    file_put_contents($publica.'/manual/videos/indice.json', json_encode([
        'carga-productos' => ['titulo' => 'Carga tus productos', 'descripcion' => 'Nombre, precio y stock.', 'tema' => 'carga-rapida', 'segundos' => 65],
        'sin-archivo' => ['titulo' => 'Video que aún no se generó', 'segundos' => 30],
    ]));
    file_put_contents($publica.'/manual/videos/carga-productos.mp4', 'mp4');
    file_put_contents($publica.'/manual/videos/carga-productos.jpg', 'jpg');
    $original = public_path();
    app()->usePublicPath($publica);
    Videos::olvidar();

    try {
        expect(array_keys(Videos::todos()))->toBe(['carga-productos']);

        $this->get(route('ayuda.tema', 'carga-rapida'))->assertOk()
            ->assertSee('data-video="carga-productos"', false)
            ->assertSee('manual/videos/carga-productos.mp4', false)
            ->assertSee('manual/videos/carga-productos.jpg', false)
            ->assertSee('Video: Carga tus productos')
            ->assertSee('1:05');

        // Sin el archivo, fuera de local no se muestra nada.
        unlink($publica.'/manual/videos/carga-productos.mp4');
        Videos::olvidar();
        $this->get(route('ayuda.tema', 'carga-rapida'))->assertOk()->assertDontSee('data-video=', false);
    } finally {
        app()->usePublicPath($original);
        Videos::olvidar();
        File::deleteDirectory($publica);
    }
});

test('la página Videos agrupa y ordena los videos, y la portada destaca los de empezar a vender', function () {
    [, $admin] = empresaConAdministrador();
    $this->actingAs($admin)->withoutVite();
    $publica = sys_get_temp_dir().'/mozistock-videos-'.uniqid();
    mkdir($publica.'/manual/videos', 0777, true);
    file_put_contents($publica.'/manual/videos/indice.json', json_encode([
        'vender' => ['titulo' => 'Video de vender', 'descripcion' => 'Cobra en el mostrador.', 'tema' => 'punto-de-venta', 'grupo' => 'inicio', 'orden' => 2, 'segundos' => 57],
        'credito' => ['titulo' => 'Video de crédito', 'descripcion' => 'Abonos.', 'tema' => 'ventas-a-credito', 'grupo' => 'despues', 'orden' => 3, 'segundos' => 70],
        'cyclone' => ['titulo' => 'Video de Cyclone', 'descripcion' => 'Catálogo central.', 'tema' => null, 'grupo' => 'cyclone', 'orden' => 5, 'segundos' => 69],
        'servicios' => ['titulo' => 'Video de servicios', 'descripcion' => 'Sin stock.', 'tema' => 'servicios', 'grupo' => 'servicios', 'orden' => 4, 'segundos' => 70],
        'productos' => ['titulo' => 'Video de productos', 'descripcion' => 'Nombre, precio y stock.', 'tema' => 'carga-rapida', 'grupo' => 'inicio', 'orden' => 1, 'segundos' => 62],
    ]));
    foreach (['vender', 'credito', 'cyclone', 'productos', 'servicios'] as $id) {
        file_put_contents($publica."/manual/videos/{$id}.mp4", 'mp4');
    }
    $original = public_path();
    app()->usePublicPath($publica);
    Videos::olvidar();

    try {
        expect(array_keys(Videos::todos()))->toBe(['productos', 'vender', 'credito', 'servicios', 'cyclone'])
            ->and(array_keys(Videos::agrupados()))->toBe(['Empieza a vender hoy', 'Cuando ya vendes', 'Empresas de servicios', 'Distribuidores de Cyclone'])
            // El video de servicios es de un tema que esta empresa no tiene: no lo ve (el de Cyclone no tiene tema).
            ->and(array_keys(Videos::visibles($admin)))->toBe(['productos', 'vender', 'credito', 'cyclone'])
            ->and(array_keys(Videos::visibles(null)))->toBe(['productos', 'vender', 'credito', 'servicios', 'cyclone'])
            ->and(array_column(Manual::visibles($admin), 'slug')[0])->toBe('videos');

        $this->get(route('ayuda.tema', 'videos'))->assertOk()
            ->assertSeeInOrder(['Empieza a vender hoy', 'Video de productos', 'Video de vender', 'Cuando ya vendes', 'Video de crédito', 'Distribuidores de Cyclone', 'Video de Cyclone'])
            ->assertSee('id="video-productos"', false)
            ->assertSee('href="'.route('ayuda.tema', 'carga-rapida').'"', false)
            ->assertSee('1:02')
            // Tarjetas pequeñas como en la portada, y un solo reproductor en un diálogo.
            ->assertSee('class="ayuda-video-mini" id="video-productos"', false)
            ->assertSee('data-test="ayuda-video-dialogo"', false)
            ->assertDontSee('<video controls', false)
            ->assertDontSee('Video de servicios')
            ->assertDontSee('Empresas de servicios');

        // Con la función Servicios aparece en su grupo, con su tema.
        activarCapacidad((int) $admin->empresa_id, 'servicios');
        $this->get(route('ayuda.tema', 'videos'))->assertOk()
            ->assertSeeInOrder(['Cuando ya vendes', 'Empresas de servicios', 'Video de servicios', 'Distribuidores de Cyclone'])
            ->assertSee('href="'.route('ayuda.tema', 'servicios').'"', false);

        $this->get(route('ayuda'))->assertOk()
            ->assertSee('data-test="ayuda-videos-portada"', false)
            ->assertSee(route('ayuda.tema', 'videos').'#video-vender', false)
            ->assertDontSee('Video de crédito');

        // Sin videos generados, la página no existe y la portada no los anuncia.
        File::delete(File::glob($publica.'/manual/videos/*.mp4'));
        Videos::olvidar();
        $this->get(route('ayuda.tema', 'videos'))->assertNotFound();
        $this->get(route('ayuda'))->assertOk()->assertDontSee('data-test="ayuda-videos-portada"', false);
    } finally {
        app()->usePublicPath($original);
        Videos::olvidar();
        File::deleteDirectory($publica);
    }
});
