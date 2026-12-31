@use('App\Enums\CategoriaCliente')
{{-- Datos opcionales del cliente (trait DatosCliente), plegados para no alargar el alta. Se abre solo si ya hay datos o
     un error; wire:ignore.self conserva abierto/cerrado entre actualizaciones y la clave lo vuelve a crear si hay error. --}}
@php
    $conErrores = $errors->hasAny(['clienteCategoria', 'clienteCiudad', 'clienteMunicipio', 'clienteZona', 'clienteDireccion']);
    $conDatos = trim($clienteCategoria.$clienteCiudad.$clienteMunicipio.$clienteZona.$clienteDireccion) !== '';
@endphp
<details class="permisos-extra" wire:ignore.self wire:key="mas-datos-cliente-{{ $conErrores ? 'error' : 'ok' }}" @if ($conErrores || $conDatos) open @endif data-test="mas-datos-cliente">
    <summary>{{ __('Más datos del cliente') }} <small>{{ __('Categoría y zona') }}</small></summary>
    <div class="fields">
        <x-campo etiqueta="Categoría de cliente" campo="clienteCategoria" style="grid-column:1/-1">
            <select id="clienteCategoria" class="select" wire:model="clienteCategoria">
                <option value="">{{ __('Sin categoría') }}</option>
                @foreach (CategoriaCliente::cases() as $opcion)
                    <option value="{{ $opcion->value }}">{{ $opcion->etiqueta() }}</option>
                @endforeach
            </select>
        </x-campo>
        <x-campo etiqueta="Ciudad" campo="clienteCiudad">
            <input id="clienteCiudad" class="input" type="text" maxlength="100" wire:model="clienteCiudad">
        </x-campo>
        <x-campo etiqueta="Municipio" campo="clienteMunicipio">
            <input id="clienteMunicipio" class="input" type="text" maxlength="100" wire:model="clienteMunicipio">
        </x-campo>
        <x-campo etiqueta="Zona" campo="clienteZona" style="grid-column:1/-1">
            <input id="clienteZona" class="input" type="text" maxlength="120" wire:model="clienteZona">
        </x-campo>
        <x-campo etiqueta="Dirección (opcional)" campo="clienteDireccion" style="grid-column:1/-1">
            <input id="clienteDireccion" class="input" type="text" maxlength="300" wire:model="clienteDireccion" placeholder="{{ __('Calle, número o enlace de ubicación') }}">
        </x-campo>
    </div>
</details>
