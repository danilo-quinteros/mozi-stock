<?php

namespace App\Support\Ayuda;

use App\Domain\Tenancy\CapacidadesEmpresa;
use App\Enums\Capacidad;
use App\Enums\Permiso;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Índice del manual de usuario (Centro de ayuda): grupos y temas en el mismo orden que el menú del sistema.
 * Cada tema es una vista Blade en resources/views/ayuda/temas/{slug}.blade.php. Las capturas que usan los
 * temas se generan con `npm run manual:capturas` (docs/MANUAL_DE_USUARIO.md).
 *
 * Un tema con capacidad solo se muestra a empresas que la tienen activa, como el módulo del sistema; el tema
 * de suscripción solo existe en el modo SaaS. El manual no muestra datos de ninguna empresa.
 *
 * @phpstan-type Tema array{slug: string, grupo: string, titulo: string, resumen: string, icono: string, capacidad: ?Capacidad, saas: bool, rutas: list<string>, palabras: string}
 */
final class Manual
{
    /**
     * Grupos del menú del manual con su icono (App\Support\Iconos).
     *
     * @var array<string, string>
     */
    public const GRUPOS = [
        'Inicio' => 'dashboard',
        'Ventas y finanzas' => 'cart',
        'Inventario' => 'box',
        'Producción' => 'scale',
        'Gestión' => 'users',
        'Reportes' => 'chart',
        'Cuenta' => 'user',
    ];

    /**
     * @return list<Tema>
     */
    public static function temas(): array
    {
        return [
            // Inicio
            self::tema('videos', 'Inicio', 'Videos', 'Videos de un minuto, con voz y subtítulos: carga tus productos, compra y vende desde el primer día.', 'play', [], 'video videos tutorial ver aprender empezar vender primer dia carga compra pos'),
            self::tema('primeros-pasos', 'Inicio', 'Primeros pasos', 'La guía de configuración, el menú, la sucursal de trabajo y cómo pedir ayuda.', 'sparkles', [], 'empezar configurar guia inicio menu sucursal tema oscuro claro idioma ayuda'),
            self::tema('conceptos-clave', 'Inicio', 'Conceptos clave', 'Cotización y venta, vendido y cobrado, stock por sucursal y caja: las reglas que usa todo el sistema.', 'info', [], 'cotizacion venta vendido cobrado ingreso stock sucursal caja credito reglas'),
            self::tema('resumen', 'Inicio', 'Panel de inicio', 'Qué muestra la pantalla Resumen: cobros del día, valor vendido, stock bajo y más vendidos.', 'dashboard', ['dashboard'], 'resumen dashboard indicadores panel hoy'),
            self::tema('agente-mozi', 'Inicio', 'Agente Mozi', 'Pregúntale a la inteligencia artificial por tus ventas, cobros y stock, y recibe tablas y gráficos.', 'sparkles', ['agente-mozi'], 'ia inteligencia artificial preguntas lienzo graficos asistente chat'),

            // Ventas y finanzas
            self::tema('pedidos-y-ventas', 'Ventas y finanzas', 'Pedidos y ventas', 'Prepara cotizaciones, confírmalas como ventas y elige la forma de pago.', 'cart', ['pedidos.index', 'pedidos.crear', 'pedidos.editar', 'ventas.ver'], 'pedido cotizacion venta confirmar imprimir cliente descuento lista de precio'),
            self::tema('punto-de-venta', 'Ventas y finanzas', 'Punto de venta (POS)', 'Venta rápida en mostrador con buscador, lector de código de barras y cobro en un paso.', 'pos', ['pos'], 'pos venta rapida mostrador escaner codigo de barras ticket atajos f2 f4 f8'),
            self::tema('formas-de-pago', 'Ventas y finanzas', 'Formas de pago', 'Efectivo, electrónico, mixto y crédito: cuánto se cobra y qué queda pendiente.', 'wallet', [], 'efectivo electronico qr transferencia mixto credito cuota inicial pago'),
            self::tema('ventas-a-credito', 'Ventas y finanzas', 'Ventas a crédito y abonos', 'Vende a crédito, define vencimientos o cuotas y registra cada abono en el Historial de pagos.', 'credit', ['creditos.historial'], 'credito abono cuota saldo pendiente historial de pagos vencimiento cobrar'),
            self::tema('devoluciones', 'Ventas y finanzas', 'Devoluciones', 'Devuelve productos de una venta: reduce el saldo o reembolsa, y repone el stock si corresponde.', 'refresh', ['ventas.devolucion'], 'devolucion reembolso cambiar producto defectuoso'),
            self::tema('despachos', 'Ventas y finanzas', 'Despachos', 'Ventas Por despachar, Despachado y Entregado: la salida del almacén sin mover stock ni dinero.', 'truck', [], 'despacho entrega almacen distribuidora entregado', Capacidad::Despachos),
            self::tema('cocina', 'Ventas y finanzas', 'Pedidos en cocina', 'El botón flotante En cocina y cómo entregar los pedidos del restaurante.', 'cocina', [], 'cocina restaurante mesa entregar demora', Capacidad::Cocina),
            self::tema('mi-caja', 'Ventas y finanzas', 'Mi caja y turnos', 'Abre tu caja, vende y cobra en tu turno y ciérralo contando el efectivo.', 'cash', [], 'caja turno abrir cerrar arqueo fondo inicial efectivo vendedor'),
            self::tema('cuentas-por-cobrar', 'Ventas y finanzas', 'Cuentas por cobrar', 'Lo que te deben: créditos, cuentas manuales y el cobro a un cliente repartido entre sus deudas.', 'wallet', ['creditos.index', 'creditos.cobrar', 'creditos.cuenta'], 'cuentas por cobrar deudas clientes cobro vencido cuenta manual'),
            self::tema('cuentas-por-pagar', 'Ventas y finanzas', 'Cuentas por pagar', 'Lo que debes a proveedores: compras y egresos con saldo y obligaciones manuales.', 'receipt', ['cuentas-pagar.index', 'cuentas-pagar.ver'], 'cuentas por pagar deuda proveedor obligacion pago'),
            self::tema('egresos', 'Ventas y finanzas', 'Egresos', 'Registra gastos operativos como alquiler, sueldos y servicios, con su categoría.', 'expense', ['egresos.index'], 'egreso gasto alquiler sueldo servicios categoria corregir anular error monto equivocado'),
            self::tema('facturacion-siat', 'Ventas y finanzas', 'Facturación SIAT', 'Conecta tu empresa con Impuestos Nacionales y emite facturas al confirmar ventas.', 'receipt', ['facturacion'], 'factura siat impuestos sin nit token firma digital anular'),

            // Inventario
            self::tema('productos', 'Inventario', 'Productos', 'Crea y edita productos, precios, unidades, categorías y alertas de stock mínimo.', 'box', ['productos.index', 'productos.crear', 'productos.editar'], 'producto precio categoria unidad codigo de barras imagen stock minimo'),
            self::tema('servicios', 'Inventario', 'Servicios', 'Crea tus servicios con nombre y precio, sin stock, y cóbralos en el punto de venta como un producto.', 'tool', ['servicios.index', 'servicios.crear', 'servicios.editar'], 'servicio servicios taller peluqueria consultorio mano de obra sin stock cobrar trabajo', Capacidad::Servicios),
            self::tema('carga-rapida', 'Inventario', 'Carga rápida de productos', 'Escribe nombre, precio y stock de muchos productos en una sola pantalla, sin Excel.', 'table', ['productos.carga-rapida'], 'carga rapida masiva lista productos precio stock inicial sin excel empezar vender primer dia'),
            self::tema('importar-productos', 'Inventario', 'Importar productos', 'Sube tu lista en Excel o CSV, indica las columnas y revisa antes de importar.', 'upload', ['productos.importar'], 'importar excel csv lista masiva carga inicial'),
            self::tema('tallas-y-colores', 'Inventario', 'Tallas y colores', 'Modelos con combinaciones de talla y color, cada una con su propio stock.', 'tag', ['productos.modelos.crear', 'productos.modelos.ver', 'productos.modelos.editar', 'productos.modelos.agrupar', 'configuracion.tallas-colores'], 'talla color modelo variante ropa calzado combinacion', Capacidad::Variantes),
            self::tema('compras', 'Inventario', 'Compras', 'Registra compras a proveedores: ingresa el stock y paga al contado, a crédito o en parte.', 'truck', ['compras.index', 'compras.crear', 'compras.ver'], 'compra proveedor costo ingreso mercaderia credito corregir anular error precio equivocado'),
            self::tema('ajustes-y-traspasos', 'Inventario', 'Ajustes y traspasos', 'Entradas, salidas, correcciones de stock y traspasos entre sucursales con su historial.', 'swap', ['inventario.movimientos', 'inventario.ajuste', 'inventario.traspaso'], 'ajuste entrada salida merma traspaso sucursal historial inventario'),
            self::tema('vencimientos', 'Inventario', 'Lotes y vencimientos', 'Stock por lote, lo que vence pronto, lo vencido y la regularización de lotes.', 'calendar', ['inventario.vencimientos', 'inventario.lote'], 'lote vencimiento vencido farmacia regularizar trazabilidad', Capacidad::LotesVencimientos),

            // Producción
            self::tema('materias-primas', 'Producción', 'Materias primas', 'Insumos y envases del almacén de producción, su stock, costo promedio y sugerencia de compra.', 'box', ['produccion.materias', 'produccion.materias.crear', 'produccion.materias.editar'], 'materia prima insumo envase sugerencia de compra costo promedio', Capacidad::Produccion),
            self::tema('recetas', 'Producción', 'Recetas', 'Qué materias primas lleva cada producto que fabricas, con versiones.', 'table', ['produccion.recetas', 'produccion.recetas.crear', 'produccion.recetas.ver', 'produccion.recetas.editar'], 'receta formula version cantidad base', Capacidad::Produccion),
            self::tema('ordenes-de-produccion', 'Producción', 'Órdenes de producción', 'Emite, aprueba y finaliza órdenes: consumo de materias primas y producto terminado con lote.', 'receipt', ['produccion.ordenes', 'produccion.ordenes.crear', 'produccion.ordenes.ver', 'produccion.ordenes.editar', 'produccion.ordenes.finalizar'], 'orden produccion fabricar aprobar finalizar merma lote', Capacidad::Produccion),
            self::tema('envasado', 'Producción', 'Envasado', 'Pasa un granel a sus presentaciones con el mismo lote y su costo.', 'swap', ['produccion.envasados', 'produccion.envasados.crear', 'produccion.envasados.ver'], 'envasado granel presentacion botella envase', Capacidad::Produccion),
            self::tema('reportes-de-produccion', 'Producción', 'Reportes de producción', 'Lo producido, el rendimiento, el costo y el consumo teórico contra el real.', 'chart', ['produccion.reportes'], 'reporte produccion rendimiento costo consumo', Capacidad::Produccion),

            // Gestión
            self::tema('clientes', 'Gestión', 'Clientes', 'Directorio de clientes con su ficha, ventas, cobros y saldo.', 'users', ['clientes.index', 'clientes.crear', 'clientes.ver', 'clientes.editar'], 'cliente ci nit ficha historial'),
            self::tema('proveedores', 'Gestión', 'Proveedores', 'Directorio de proveedores y sus compras.', 'building', ['proveedores.index', 'proveedores.ver'], 'proveedor nit compras ficha'),
            self::tema('sucursales-y-cajas', 'Gestión', 'Sucursales y cajas', 'Crea sucursales y cajas, y asigna qué vendedor cobra en cada una.', 'store', ['sucursales.index'], 'sucursal caja compartida individual vendedor asignar'),
            self::tema('usuarios-y-roles', 'Gestión', 'Usuarios y roles', 'Crea usuarios, asígnales rol, sucursal y caja, y define qué puede hacer cada rol.', 'shield', ['usuarios.index', 'usuarios.crear', 'usuarios.editar', 'usuarios.roles.crear', 'usuarios.roles.editar'], 'usuario rol permiso vendedor encargado administrador contraseña'),

            // Reportes
            self::tema('caja-y-arqueo', 'Reportes', 'Caja y arqueo', 'Cuánto entró y salió, el efectivo que debe haber en cada caja y los cierres de turno.', 'cash', [], 'caja arqueo cierre turno faltante sobrante movimientos dinero'),
            self::tema('reportes-generales', 'Reportes', 'Reportes generales', 'Cobros reales, valor vendido, devoluciones, stock y saldos por cobrar, con exportación CSV.', 'chart', ['reportes'], 'reporte cobros ventas stock saldos exportar csv'),

            // Cuenta
            self::tema('mi-empresa', 'Cuenta', 'Mi empresa', 'Datos del negocio, tipo de negocio y funciones que se activan.', 'store', ['configuracion'], 'empresa configuracion rubro funciones datos negocio'),
            self::tema('suscripcion', 'Cuenta', 'Mi suscripción', 'Tu plan, el vencimiento, el pago con QR y el envío del comprobante.', 'subscription', ['suscripcion'], 'suscripcion plan pago qr comprobante vencimiento mensualidad', null, true),
            self::tema('mi-cuenta', 'Cuenta', 'Mi cuenta', 'Tu nombre, correo, contraseña, verificación en dos pasos y llaves de acceso.', 'user', ['profile.edit', 'security.edit', 'appearance.edit'], 'cuenta perfil contraseña correo dos pasos 2fa llave de acceso passkey'),
        ];
    }

    /**
     * @param  list<string>  $rutas  rutas de las pantallas que explica el tema (la primera abre «Abrir esta pantalla»)
     * @return Tema
     */
    private static function tema(string $slug, string $grupo, string $titulo, string $resumen, string $icono, array $rutas = [], string $palabras = '', ?Capacidad $capacidad = null, bool $saas = false): array
    {
        return ['slug' => $slug, 'grupo' => $grupo, 'titulo' => $titulo, 'resumen' => $resumen, 'icono' => $icono,
            'capacidad' => $capacidad, 'saas' => $saas, 'rutas' => $rutas, 'palabras' => $palabras];
    }

    /**
     * Temas que ve el usuario: los de capacidades que su empresa no tiene no existen para él. Sin sesión (null),
     * el manual completo.
     *
     * @return list<Tema>
     */
    public static function visibles(?User $usuario): array
    {
        $saas = config('mozistock.deployment_mode') === 'saas';
        $empresaId = $usuario?->perteneceAEmpresa() ? (int) $usuario->empresa_id : null;
        $capacidades = $empresaId === null ? null : app(CapacidadesEmpresa::class)->activas($empresaId);

        return array_values(array_filter(self::temas(), function (array $tema) use ($saas, $capacidades): bool {
            if ($tema['saas'] && ! $saas) {
                return false;
            }

            // La página Videos aparece cuando hay al menos un video generado (public/manual/videos).
            if ($tema['slug'] === 'videos' && Videos::todos() === []) {
                return false;
            }

            // Sin empresa (MoziStudios) o sin sesión se ve el manual completo.
            return $tema['capacidad'] === null || $capacidades === null || in_array($tema['capacidad'], $capacidades, true);
        }));
    }

    /**
     * Temas visibles agrupados en el orden del menú.
     *
     * @return array<string, list<Tema>>
     */
    public static function agrupados(?User $usuario): array
    {
        $grupos = array_fill_keys(array_keys(self::GRUPOS), []);

        foreach (self::visibles($usuario) as $tema) {
            $grupos[$tema['grupo']][] = $tema;
        }

        return array_filter($grupos);
    }

    /**
     * @return Tema|null
     */
    public static function visible(?User $usuario, string $slug): ?array
    {
        foreach (self::visibles($usuario) as $tema) {
            if ($tema['slug'] === $slug) {
                return $tema;
            }
        }

        return null;
    }

    /**
     * Pantallas que solo abre el administrador (las protege su policy, no un permiso del rol).
     */
    private const SOLO_ADMINISTRADOR = ['sucursales.index', 'usuarios.index', 'usuarios.crear', 'usuarios.roles.crear', 'configuracion', 'configuracion.tallas-colores', 'suscripcion', 'facturacion'];

    /**
     * Enlace «Abrir esta pantalla» del tema: la primera ruta del tema sin parámetros que el usuario puede abrir.
     * Null sin sesión, si no pertenece a una empresa o si su rol no la abre (así el manual no lleva a un 403).
     *
     * @param  Tema  $tema
     */
    public static function pantalla(?User $usuario, array $tema): ?string
    {
        if ($usuario === null || ! $usuario->perteneceAEmpresa()) {
            return null;
        }

        $candidatas = match ($tema['slug']) {
            'mi-caja', 'caja-y-arqueo' => ['caja'],
            'despachos' => ['pedidos.index'],
            default => $tema['rutas'],
        };

        foreach ($candidatas as $nombre) {
            $ruta = Route::getRoutes()->getByName($nombre);

            if ($ruta === null || $ruta->parameterNames() !== [] || ! self::puedeAbrir($usuario, $ruta->gatherMiddleware(), $nombre)) {
                continue;
            }

            return route($nombre, $tema['slug'] === 'despachos' ? ['pestana' => 'despachos'] : []);
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private static function puedeAbrir(User $usuario, array $middleware, string $nombre): bool
    {
        if (in_array($nombre, self::SOLO_ADMINISTRADOR, true) && ! $usuario->esAdministrador()) {
            return false;
        }

        foreach ($middleware as $capa) {
            if (is_string($capa) && str_starts_with($capa, 'permiso:')) {
                $permiso = Permiso::tryFrom(substr($capa, 8));

                if ($permiso === null || ! $usuario->tienePermiso($permiso)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Tema que explica la pantalla abierta (botón «?» de la barra superior). Sin tema propio, el índice.
     */
    public static function slugParaRuta(User $usuario, ?string $ruta, mixed $pestana = null): ?string
    {
        if ($ruta === null) {
            return null;
        }

        // «caja» es Mi caja para quien cobra y Caja y arqueo para quien supervisa.
        if ($ruta === 'caja') {
            return $usuario->supervisaCajas() ? 'caja-y-arqueo' : 'mi-caja';
        }

        $candidatos = $ruta === 'pedidos.index' && $pestana === 'despachos' ? ['despachos'] : [];

        foreach (self::visibles($usuario) as $tema) {
            if (in_array($ruta, $tema['rutas'], true)) {
                $candidatos[] = $tema['slug'];
            }
        }

        foreach ($candidatos as $slug) {
            if (self::visible($usuario, $slug) !== null) {
                return $slug;
            }
        }

        return null;
    }
}
