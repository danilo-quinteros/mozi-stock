{{-- Datos opcionales del cliente en el alta rápida de pedidos y POS, plegados para no alargarla. Se abre solo si ya hay datos o
     un error; wire:ignore.self conserva abierto/cerrado entre actualizaciones y la clave lo vuelve a crear si hay error. --}}
@php
    $conErrores = $errors->hasAny(['clienteCategoria', 'clienteCiudad', 'clienteMunicipio', 'clienteZona', 'clienteDireccion']);
    $conDatos = trim($clienteCategoria.$clienteCiudad.$clienteMunicipio.$clienteZona.$clienteDireccion) !== '';
@endphp
<details class="permisos-extra" wire:ignore.self wire:key="mas-datos-cliente-{{ $conErrores ? 'error' : 'ok' }}" @if ($conErrores || $conDatos) open @endif data-test="mas-datos-cliente">
    <summary>{{ __('Más datos del cliente') }} <small>{{ __('Categoría y zona') }}</small></summary>
    @include('livewire.contactos.partials.campos-mas-datos-cliente')
</details>
