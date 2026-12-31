<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Seguridad') }}</div>
            <h1>{{ $editandoId ? __('Editar usuario') : __('Nuevo usuario') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Un usuario con rol trabaja en la sucursal asignada salvo que su rol le permita todas. Los usuarios no se eliminan: se desactivan para conservar su historial.') }}</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="{{ $volver }}"><x-icon name="arrow-left" /> {{ __('Usuarios') }}</a>
        </div>
    </div>

    <form wire:submit="guardar">
        <div class="stack" style="max-width:860px">
            <section class="card card-pad" data-test="usuario-acceso">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="user" /></span>{{ __('Datos de acceso') }}</div></div>
                <div class="fields">
                    <x-campo etiqueta="Nombre" campo="name">
                        <input id="name" class="input" type="text" wire:model="name" maxlength="255" required autofocus>
                    </x-campo>
                    <x-campo etiqueta="Correo de acceso" campo="email">
                        <input id="email" class="input" type="email" wire:model="email" maxlength="255" placeholder="{{ __('usuario@empresa.com') }}" required>
                    </x-campo>
                    <x-campo :etiqueta="$editandoId ? 'Nueva contraseña (opcional)' : 'Contraseña inicial'" campo="password">
                        <input id="password" class="input" type="password" wire:model="password" autocomplete="new-password" @required(! $editandoId)>
                    </x-campo>
                    <x-campo etiqueta="Confirmar contraseña" campo="password_confirmation">
                        <input id="password_confirmation" class="input" type="password" wire:model="password_confirmation" autocomplete="new-password" @required(! $editandoId)>
                    </x-campo>
                </div>
                <p class="subtle" style="margin:12px 0 0">{{ __('Mínimo 12 caracteres, con letras y números.') }}</p>

                @if ($editandoId)
                    <label class="row" style="margin-top:16px">
                        <input type="checkbox" wire:model="activo" @disabled($editandoPropiaCuenta)>
                        <span>{{ __('Usuario activo') }}</span>
                    </label>
                    @if ($editandoPropiaCuenta)<p class="subtle" style="margin:8px 0 0">{{ __('No puedes cambiar tu propio tipo ni desactivar tu cuenta.') }}</p>@endif
                @endif
            </section>

            <section class="card card-pad" data-test="usuario-trabajo">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="shield" /></span>{{ __('Rol y lugar de trabajo') }}</div></div>
                <div class="fields">
                    <x-campo etiqueta="Tipo" campo="tipo">
                        <select id="tipo" class="select" wire:model.live="tipo" @disabled($editandoPropiaCuenta)>
                            <option value="usuario">{{ __('Usuario con rol') }}</option>
                            <option value="administrador">{{ __('Administrador') }}</option>
                        </select>
                    </x-campo>
                    <x-campo etiqueta="Rol" campo="rol_id">
                        @if ($esUsuario)
                            <select id="rol_id" class="select" wire:model.live="rol_id" required>
                                <option value="">{{ $roles->isEmpty() ? __('Crea un rol primero') : __('Selecciona un rol') }}</option>
                                @foreach ($roles as $opcion)
                                    <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                                @endforeach
                            </select>
                        @else
                            <select id="rol_id" class="select" disabled><option>{{ __('Todos los permisos') }}</option></select>
                        @endif
                    </x-campo>
                    <x-campo etiqueta="Sucursal" campo="sucursal_id">
                        @if ($esUsuario)
                            <select id="sucursal_id" class="select" wire:model.live="sucursal_id" required>
                                <option value="">{{ __('Selecciona una sucursal') }}</option>
                                @foreach ($sucursales as $sucursal)
                                    <option value="{{ $sucursal->id }}">{{ $sucursal->nombre }}</option>
                                @endforeach
                            </select>
                        @else
                            <select id="sucursal_id" class="select" disabled><option>{{ __('Todas las sucursales') }}</option></select>
                        @endif
                    </x-campo>
                    <x-campo etiqueta="Caja asignada" campo="caja_id">
                        @if ($esUsuario)
                            <select id="caja_id" class="select" wire:model="caja_id" @required($necesitaCaja) @disabled($cajasDisponibles->isEmpty())>
                                <option value="">{{ $cajasDisponibles->isEmpty() ? __('Sin cajas en esta sucursal') : ($necesitaCaja ? __('Selecciona una caja') : __('Sin caja (supervisa cajas)')) }}</option>
                                @foreach ($cajasDisponibles as $caja)
                                    <option value="{{ $caja->id }}">{{ $caja->nombre }} {{ $caja->es_principal ? __('(Principal)') : '' }}</option>
                                @endforeach
                            </select>
                            <small class="subtle" style="display:block;margin-top:6px">{{ $necesitaCaja
                                ? __('Su rol usa su caja: solo cajas de su sucursal. Varios usuarios pueden compartir una caja y trabajan en el mismo turno.')
                                : __('Opcional: su rol supervisa cajas o no usa caja.') }}</small>
                        @else
                            <select id="caja_id" class="select" disabled><option>{{ __('Todas las cajas (supervisa)') }}</option></select>
                        @endif
                    </x-campo>
                </div>

                @if ($esUsuario)
                    {{-- wire:ignore.self conserva abierto/cerrado entre actualizaciones; el contenido sí se actualiza. --}}
                    <details class="permisos-extra" wire:ignore.self @if ($permisos_extra !== []) open @endif data-test="permisos-extra">
                        <summary>{{ __('Permisos extra') }} <small>{{ $permisos_extra === [] ? __('Solo suman a los de su rol') : trans_choice('{1} 1 extra|[2,*] :n extra', count($permisos_extra), ['n' => count($permisos_extra)]) }}</small></summary>
                        @error('permisos_extra')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                        @error('permisos_extra.*')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                        @include('livewire.empresa.partials.casillas-permisos', ['modelo' => 'permisos_extra', 'marcados' => $permisos_extra, 'sinStock' => $sinStock, 'delRol' => $delRol, 'requeridos' => $requeridos, 'grupos' => $grupos, 'ocultos' => $ocultos])
                    </details>
                @else
                    <p class="subtle" style="margin:12px 0 0">{{ __('El administrador tiene todos los permisos y gestiona usuarios, roles, sucursales y la suscripción.') }}</p>
                @endif
            </section>

            <div class="product-form-actions producto-form-final">
                <a class="btn ghost" href="{{ $volver }}">{{ __('Cancelar') }}</a>
                <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="guardar"><x-icon name="check" /> {{ __('Guardar') }}</button>
            </div>
        </div>
    </form>
</div>
