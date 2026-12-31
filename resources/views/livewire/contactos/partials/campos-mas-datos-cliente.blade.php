{{-- Categoría, ubicación y dirección del cliente (trait DatosCliente): en la página del cliente van a la vista; en el alta
     rápida de pedidos y POS, plegados (mas-datos-cliente). --}}
<div class="fields">
    <x-campo etiqueta="Categoría de cliente" campo="clienteCategoria" style="grid-column:1/-1">
        <select id="clienteCategoria" class="select" wire:model="clienteCategoria">
            <option value="">{{ __('Sin categoría') }}</option>
            @foreach (\App\Enums\CategoriaCliente::cases() as $opcion)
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
