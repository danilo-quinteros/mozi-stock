@php
    $usuario = auth()->user();
    $administra = $usuario->esAdministrador();
    // Cada entrada se muestra con el mismo permiso que exige su pantalla (ESPECIFICACION_PERMISOS.md § 4).
    $puede = fn (\App\Enums\Permiso $permiso): bool => $usuario->tienePermiso($permiso);
    $saas = config('mozistock.deployment_mode') === 'saas';
    // Indicador de vencimiento (§ 8.5: correo + panel); solo para administradores.
    $plan = $administra && $saas ? \App\Models\Suscripcion::query()->first(['id', 'empresa_id', 'vencimiento']) : null;
    $situacion = $plan?->estado();
    $alertaCuenta = $situacion === null || $situacion === \App\Enums\EstadoSuscripcion::AlDia ? null : $situacion;
    // Cada entrada lleva ruta, patrón activo, icono (App\Support\Iconos), visibilidad por permiso y
    // la etiqueta corta del menú colapsado; $parametros, si abre la pantalla con un filtro.
    $enlace = fn (string $etiqueta, string $ruta, string $patron, string $icono, bool $visible = true, ?string $corto = null, array $parametros = []) => compact('etiqueta', 'ruta', 'patron', 'icono', 'visible', 'corto', 'parametros');
    // Icono y etiqueta corta de cada grupo en el menú colapsado (sus enlaces se abren en un panel flotante).
    $iconosGrupo = [
        'Ventas y finanzas' => ['cart', 'Ventas'],
        'Inventario' => ['box', 'Inventario'],
        'Producción' => ['scale', 'Producción'],
        'Gestión' => ['users', 'Gestión'],
        'Reportes' => ['chart', 'Reportes'],
    ];
    // Producción (ESPECIFICACION_PRODUCCION.md § 3): permiso produccion.gestionar con la capacidad activa.
    $produce = $usuario->perteneceAEmpresa() && \Illuminate\Support\Facades\Gate::allows('usar-produccion');
    // Listas con Cyclone (ESPECIFICACION_LISTAS_COMPARTIDAS.md § 2): submenú de Ventas (Cyclone) o de Inventario (distribuidora).
    $ladoListas = $usuario->perteneceAEmpresa() ? \App\Domain\ListasCompartidas\Listas::lado($usuario) : null;
    $grupos = [
        'Ventas y finanzas' => [
            $enlace('Pedidos', 'pedidos.index', 'pedidos.*|ventas.*|pos', 'cart', $puede(\App\Enums\Permiso::VentasVer), 'Pedidos'),
            $enlace('Ventas a distribuidoras', 'ventas-distribuidoras.index', 'ventas-distribuidoras.*', 'send', $ladoListas === \App\Domain\ListasCompartidas\Listas::LADO_CYCLONE, 'Distrib.'),
            // Mi caja: quien usa su caja sin supervisar; quien supervisa entra por Caja y arqueo.
            $enlace('Mi caja', 'caja', 'caja', 'cash', $puede(\App\Enums\Permiso::CajaOperar) && ! $usuario->supervisaCajas(), 'Caja'),
            $enlace('Cuentas por cobrar', 'creditos.index', 'creditos.*', 'wallet', $puede(\App\Enums\Permiso::CreditosVer), 'Cobrar'),
            $enlace('Cuentas por pagar', 'cuentas-pagar.index', 'cuentas-pagar.*', 'receipt', $puede(\App\Enums\Permiso::CuentasPagarGestionar), 'Pagar'),
            $enlace('Egresos', 'egresos.index', 'egresos.*', 'expense', $puede(\App\Enums\Permiso::EgresosGestionar)),
            ],
        'Inventario' => [
            $enlace('Productos', 'productos.index', 'productos.*', 'box'),
            // Servicios (ESPECIFICACION_SERVICIOS.md § 2): solo con la capacidad; mismo acceso que Productos.
            $enlace('Servicios', 'servicios.index', 'servicios.*', 'tool', $usuario->perteneceAEmpresa() && \Illuminate\Support\Facades\Gate::allows('capacidad', \App\Enums\Capacidad::Servicios)),
            $enlace('Compras', 'compras.index', 'compras.*', 'truck', $puede(\App\Enums\Permiso::ComprasGestionar)),
            $enlace('Compras a Cyclone', 'compras-cyclone.index', 'compras-cyclone.*', 'send', $ladoListas === \App\Domain\ListasCompartidas\Listas::LADO_DISTRIBUIDORA, 'Cyclone'),
            $enlace('Ajustes y traspasos', 'inventario.movimientos', 'inventario.movimientos|inventario.ajuste|inventario.traspaso', 'swap', $puede(\App\Enums\Permiso::InventarioHistorial), 'Ajustes'),
            // Lotes y vencimientos § 4: dentro de Inventario; el permiso solo cuenta con la capacidad activa.
            $enlace('Vencimientos', 'inventario.vencimientos', 'inventario.vencimientos|inventario.lote', 'calendar', $puede(\App\Enums\Permiso::InventarioVencimientos)),
        ],
        'Producción' => [
            $enlace('Órdenes', 'produccion.ordenes', 'produccion.ordenes|produccion.ordenes.*', 'receipt', $produce),
            $enlace('Envasado', 'produccion.envasados', 'produccion.envasados|produccion.envasados.*', 'swap', $produce),
            $enlace('Recetas', 'produccion.recetas', 'produccion.recetas|produccion.recetas.*', 'table', $produce),
            $enlace('Materias primas', 'produccion.materias', 'produccion.materias|produccion.materias.*', 'box', $produce, 'Materias'),
            // Las compras de siempre, solo con materias primas (App\Livewire\Concerns\ComprasDeMateriaPrima).
            $enlace('Compras MT', 'compras.index', 'compras.*', 'truck', $produce && $puede(\App\Enums\Permiso::ComprasGestionar), parametros: ['materia_prima' => 1]),
            $enlace('Reportes de producción', 'produccion.reportes', 'produccion.reportes|produccion.reportes.*', 'chart', $produce, 'Reportes'),
        ],
        'Gestión' => [
            $enlace('Clientes', 'clientes.index', 'clientes.*', 'users'),
            $enlace('Proveedores', 'proveedores.index', 'proveedores.*', 'building', $puede(\App\Enums\Permiso::ProveedoresGestionar)),
            $enlace('Sucursales y cajas', 'sucursales.index', 'sucursales.*', 'store', $administra, 'Sucursales'),
            $enlace('Usuarios', 'usuarios.index', 'usuarios.*', 'shield', $administra),
        ],
        'Reportes' => [
            $enlace('Caja y arqueo', 'caja', 'caja|caja.*', 'cash', $usuario->supervisaCajas(), 'Caja'),
            $enlace('Reportes generales', 'reportes', 'reportes|reportes.*', 'chart', $puede(\App\Enums\Permiso::ReportesVer), 'Reportes'),
        ],
    ];
    // Despachos (rubro distribuidora): es la pestaña Despachos de Pedidos, con acceso directo en el menú.
    $conDespachos = $usuario->perteneceAEmpresa() && \Illuminate\Support\Facades\Gate::allows('capacidad', \App\Enums\Capacidad::Despachos);
    $despachosActivo = $conDespachos && request()->routeIs('pedidos.index') && request()->query('pestana') === 'despachos';
    // Con Despachos abierto, Pedidos no se marca como activo; y de Compras y Compras MT, solo la que se está viendo.
    $comprasMt = $produce && request()->boolean('materia_prima');
    $esActivo = fn (array $item): bool => request()->routeIs(...explode('|', $item['patron'])) && ! ($despachosActivo && $item['ruta'] === 'pedidos.index')
        && ($item['ruta'] !== 'compras.index' || $comprasMt === ($item['parametros'] !== []));
    $agenteActivo = request()->routeIs('agente-mozi');
    $agenteSinPlan = \Illuminate\Support\Facades\Gate::denies('usar-agente-mozi') && \Illuminate\Support\Facades\Gate::allows('ofrecer-agente-mozi');
    $cuentaActiva = request()->routeIs('*.edit');
    $empresaActiva = request()->routeIs('configuracion', 'configuracion.*', 'suscripcion', 'suscripcion.*', 'facturacion');
@endphp
<nav class="nav-scroll nav-groups" aria-label="{{ __('Navegación principal') }}">
    <div class="nav-label">{{ __('Inicio') }}</div>
    <a class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" title="{{ __('Resumen') }}"><span class="nav-symbol"><x-icon name="dashboard" /></span><span class="nav-text">{{ __('Resumen') }}</span><span class="nav-short">{{ __('Inicio') }}</span></a>
    {{-- Sin el agente en el plan, el administrador lo sigue viendo (con candado) y al abrirlo recibe el aviso para cambiar de plan. --}}
    @if ($agenteSinPlan || \Illuminate\Support\Facades\Gate::allows('usar-agente-mozi'))
        <a class="nav-item nav-agente {{ $agenteActivo ? 'active' : '' }}" href="{{ route('agente-mozi') }}" title="{{ $agenteSinPlan ? __('Agente Mozi · No incluido en tu plan') : __('Agente Mozi') }}" @if ($agenteActivo) aria-current="page" @endif><span class="nav-symbol"><x-icon name="sparkles" /></span><span class="nav-text">{{ __('Agente Mozi') }}</span><span class="nav-short">{{ __('Mozi') }}</span>@if ($agenteSinPlan && ! $agenteActivo)<span class="nav-candado" data-test="nav-agente-sin-plan"><x-icon name="lock" size="sm" /></span>@endif</a>
    @endif
    @if ($conDespachos)
        <a class="nav-item {{ $despachosActivo ? 'active' : '' }}" href="{{ route('pedidos.index', ['pestana' => 'despachos']) }}" title="{{ __('Despachos') }}" @if ($despachosActivo) aria-current="page" @endif data-test="nav-despachos"><span class="nav-symbol"><x-icon name="truck" /></span><span class="nav-text">{{ __('Despachos') }}</span><span class="nav-short">{{ __('Despachos') }}</span></a>
    @endif
    @if ($usuario->perteneceAEmpresa())
        @foreach ($grupos as $grupo => $items)
            @php
                $items = array_filter($items, fn ($item) => $item['visible']);
                $abierto = collect($items)->contains($esActivo);
            @endphp
            @continue($items === [])
            <details class="nav-group {{ $abierto ? 'has-active' : '' }}" @if ($abierto) open @endif>
                <summary title="{{ __($grupo) }}"><span class="nav-symbol nav-group-symbol"><x-icon :name="$iconosGrupo[$grupo][0]" /></span><span class="nav-group-title">{{ __($grupo) }}</span><span class="nav-short">{{ __($iconosGrupo[$grupo][1]) }}</span><span class="group-chevron"><x-icon name="chevron-down" size="sm" /></span></summary>
                <div class="nav-subitems">
                    <div class="nav-flyout-title">{{ __($grupo) }}</div>
                    @foreach ($items as $item)
                        @php($activo = $esActivo($item))
                        <a class="nav-item {{ $activo ? 'active' : '' }}" href="{{ route($item['ruta'], $item['parametros']) }}" title="{{ __($item['etiqueta']) }}" @if ($activo) aria-current="page" @endif><span class="nav-symbol"><x-icon :name="$item['icono']" /></span><span class="nav-text">{{ __($item['etiqueta']) }}</span><span class="nav-short">{{ __($item['corto'] ?? $item['etiqueta']) }}</span></a>
                    @endforeach
                </div>
            </details>
        @endforeach
    @endif
    <div class="nav-label">{{ __('Cuenta') }}</div>

    @if ($usuario->perteneceAEmpresa() && $administra)
        <a class="nav-item {{ $empresaActiva ? 'active' : '' }}" href="{{ route('configuracion') }}" title="{{ __('Mi empresa') }}" @if ($empresaActiva) aria-current="page" @endif><span class="nav-symbol"><x-icon name="store" /></span><span class="nav-text">{{ __('Mi empresa') }}</span><span class="nav-short">{{ __('Empresa') }}</span>@if ($alertaCuenta)<span class="badge {{ $alertaCuenta->insignia() }}" style="margin-left:auto">{{ $alertaCuenta->etiqueta() }}</span>@endif</a>
    @endif
    <a class="nav-item {{ $cuentaActiva ? 'active' : '' }}" href="{{ route('profile.edit') }}" title="{{ __('Mi cuenta') }}" @if ($cuentaActiva) aria-current="page" @endif><span class="nav-symbol"><x-icon name="user" /></span><span class="nav-text">{{ __('Mi cuenta') }}</span><span class="nav-short">{{ __('Cuenta') }}</span></a>

</nav>
