<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Seguridad') }}</div>
            <h1>{{ __('Usuarios y vendedores') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Permisos, accesos y trazabilidad por vendedor.') }}</p>
        </div>
        <div class="page-actions">
            @if ($pestana === 'roles')
                <a class="btn primary" href="{{ route('usuarios.roles.crear') }}"><x-icon name="plus" /> {{ __('Nuevo rol') }}</a>
            @else
                <a class="btn primary" href="{{ route('usuarios.crear') }}"><x-icon name="plus" /> {{ __('Nuevo usuario') }}</a>
            @endif
        </div>
    </div>

    <div class="grid three" style="margin-bottom:18px">
        <article class="card stat">
            <span class="stat-label">{{ __('Usuarios activos') }}</span>
            <div class="stat-value">{{ (int) $conteo->activos }}</div>
            @if ($cupo['limite'] !== null)
                <div class="stat-foot" data-test="cupo-usuarios">
                    {{ __(':uso de :limite de tu plan', ['uso' => $cupo['uso'], 'limite' => $cupo['limite']]) }}
                    @if ($cupo['uso'] >= $cupo['limite'])
                        · <a class="link" href="{{ route('suscripcion', ['extras' => 1]) }}#extras">{{ __('Sumar usuarios') }}</a>
                    @endif
                </div>
            @else
                <div class="stat-foot">{{ __('Con acceso a tu empresa') }}</div>
            @endif
        </article>
        <article class="card stat">
            <span class="stat-label">{{ __('Administradores') }}</span>
            <div class="stat-value">{{ $administradores }}</div>
            <div class="stat-foot">{{ __('Todos los permisos y todas las sucursales') }}</div>
        </article>
        <article class="card stat">
            <span class="stat-label">{{ __('Usuarios con rol') }}</span>
            <div class="stat-value">{{ (int) $conteo->con_rol }}</div>
            <div class="stat-foot">{{ trans_choice('{0} Sin roles creados|{1} 1 rol en tu empresa|[2,*] :n roles en tu empresa', $roles->count(), ['n' => $roles->count()]) }}</div>
        </article>
    </div>

    <section class="card card-pad">
        <div class="card-head">
            <div class="heading"><span class="heading-icon"><x-icon name="users" /></span>{{ __('Usuarios y vendedores') }}</div>
        </div>
        <div class="tabs" role="tablist">
            <button type="button" role="tab" class="tab {{ $pestana === 'usuarios' ? 'active' : '' }}" aria-selected="{{ $pestana === 'usuarios' ? 'true' : 'false' }}" wire:click="$set('pestana', 'usuarios')">{{ __('Usuarios') }}</button>
            <button type="button" role="tab" class="tab {{ $pestana === 'roles' ? 'active' : '' }}" aria-selected="{{ $pestana === 'roles' ? 'true' : 'false' }}" wire:click="$set('pestana', 'roles')">{{ __('Roles') }}</button>
        </div>

        @if ($pestana === 'usuarios')
            <div class="tool-row">
                <div class="search">
                    <x-icon name="search" />
                    <input class="input" type="search" wire:model.live.debounce.350ms="buscar" placeholder="{{ __('Buscar por usuario o sucursal...') }}" aria-label="{{ __('Buscar usuarios') }}">
                </div>
                <a class="btn ghost sm" href="{{ route('usuarios.exportar', array_filter(['buscar' => trim($buscar)])) }}"><x-icon name="download" size="sm" /> {{ __('Exportar CSV') }}</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Usuario') }}</th><th>{{ __('Correo') }}</th><th>{{ __('Rol') }}</th><th>{{ __('Sucursal') }}</th><th>{{ __('Caja') }}</th><th>{{ __('Estado') }}</th><th>{{ __('Acción') }}</th></tr></thead>
                    <tbody>
                        @forelse ($usuarios as $usuario)
                            <tr wire:key="usuario-{{ $usuario->id }}">
                                <td><div class="item-name"><span class="token">{{ $usuario->initials() }}</span><span><b>{{ $usuario->name }}</b>@if ($usuario->id === auth()->id())<small>{{ __('Tu cuenta') }}</small>@endif</span></div></td>
                                <td>{{ $usuario->email }}</td>
                                <td>
                                    <span class="badge info">{{ $usuario->nombreRol() }}</span>
                                    @if ($usuario->esUsuario() && $usuario->permisosExtra->isNotEmpty())
                                        @php($extras = collect(\App\Enums\Permiso::desdeClaves($usuario->permisosExtra->pluck('permiso')))->map(fn ($p) => $p->etiqueta())->implode(', '))
                                        <span class="badge secondary" title="{{ $extras }}" data-test="extras-{{ $usuario->id }}">{{ __('+:n extra', ['n' => $usuario->permisosExtra->count()]) }}</span>
                                    @endif
                                </td>
                                <td>{{ $usuario->sucursal->nombre ?? __('Todas') }}</td>
                                <td><span class="badge secondary">{{ $usuario->caja->nombre ?? ($usuario->esUsuario() ? __('Sin caja') : __('Supervisa')) }}</span></td>
                                <td><span class="badge {{ $usuario->activo ? 'success' : 'danger' }}">{{ $usuario->activo ? __('Activo') : __('Inactivo') }}</span></td>
                                <td><span class="row" style="gap:6px;flex-wrap:nowrap">
                                    <a class="btn sm ghost" href="{{ route('usuarios.editar', ['usuario' => $usuario->id] + $parametros) }}" aria-label="{{ __('Editar :nombre', ['nombre' => $usuario->name]) }}"><x-icon name="edit" size="sm" /> {{ __('Editar') }}</a>
                                    {{-- Misma regla que el Gate «impersonar», sin consultas por fila; el controlador la vuelve a validar. --}}
                                    @if ($usuario->esUsuario() && $usuario->activo)
                                        <form method="POST" action="{{ route('impersonar', $usuario) }}">@csrf
                                            <button class="btn sm ghost" type="submit" title="{{ __('Entrar como :name', ['name' => $usuario->name]) }}"><x-icon name="login" size="sm" /> {{ __('Entrar como') }}</button>
                                        </form>
                                    @endif
                                </span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="empty">{{ __('No hay usuarios que coincidan con la búsqueda.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($usuarios->hasPages())
                <div class="table-footer">
                    <span>{{ __('Página :currentpage de :lastpage', ['currentpage' => $usuarios->currentPage(), 'lastpage' => $usuarios->lastPage()]) }}</span>
                    <span class="row">
                        @unless ($usuarios->onFirstPage())<button class="btn ghost sm" type="button" wire:click="previousPage">{{ __('Anterior') }}</button>@endunless
                        @if ($usuarios->hasMorePages())<button class="btn ghost sm" type="button" wire:click="nextPage">{{ __('Siguiente') }}</button>@endif
                    </span>
                </div>
            @endif
        @else
            <div class="tool-row">
                <p class="subtle" style="margin:0">{{ __('Cada usuario tiene un rol. El administrador puede sumarle permisos extra desde su ficha.') }}</p>
            </div>
            @error('rol')<div class="notice" role="alert" style="margin-bottom:12px"><x-icon name="status-alert" /><div><p>{{ $message }}</p></div></div>@enderror
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Rol') }}</th><th>{{ __('Usuarios') }}</th><th>{{ __('Permisos') }}</th><th>{{ __('Acción') }}</th></tr></thead>
                    <tbody>
                        <tr>
                            <td><b>{{ __('Administrador') }}</b><small style="display:block" class="subtle">{{ __('Fijo: no se edita ni se elimina') }}</small></td>
                            <td>{{ $administradores }}</td>
                            <td><span class="badge success">{{ __('Todos los permisos') }}</span></td>
                            <td>—</td>
                        </tr>
                        @foreach ($roles as $rol)
                            <tr wire:key="rol-{{ $rol->id }}">
                                <td>
                                    <b>{{ $rol->nombre }}</b>
                                    <small style="display:block" class="subtle">{{ $rol->descripcion ?: ($rol->plantilla ? __('Rol por defecto') : __('Creado por la empresa')) }}</small>
                                </td>
                                <td>{{ $rol->usuarios_count }}</td>
                                <td>{{ trans_choice('{0} Sin permisos|{1} 1 permiso|[2,*] :n permisos', $rol->permisos_count, ['n' => $rol->permisos_count]) }}</td>
                                <td><span class="row" style="gap:6px;flex-wrap:nowrap">
                                    <a class="btn sm ghost" href="{{ route('usuarios.roles.editar', $rol) }}"><x-icon name="edit" size="sm" /> {{ __('Editar') }}</a>
                                    <button class="btn sm ghost" type="button" wire:click="duplicarRol({{ $rol->id }})" wire:loading.attr="disabled" wire:target="duplicarRol">{{ __('Duplicar') }}</button>
                                    @if ($rol->usuarios_count === 0)
                                        <button class="btn sm ghost" type="button" wire:click="eliminarRol({{ $rol->id }})" wire:confirm="{{ __('¿Eliminar el rol «:nombre»? No se puede deshacer.', ['nombre' => $rol->nombre]) }}">{{ __('Eliminar') }}</button>
                                    @endif
                                </span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="footnote">{{ __('Los permisos se verifican en el servidor. Solo un administrador gestiona usuarios, roles y permisos. Un rol con usuarios no se elimina: primero asígnales otro.') }}</p>
        @endif
    </section>

    <x-aviso :mensaje="$aviso" :numero="$avisoNumero" />
</div>
