<div>
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ __('Contactos') }}</div>
            <h1>{{ $clienteId ? __('Editar cliente') : __('Nuevo cliente') }}<span class="accent-text">.</span></h1>
            <p class="lead">{{ __('Datos privados de tu empresa. El CI/NIT no puede repetirse dentro de ella.') }}</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="{{ $volver }}"><x-icon name="arrow-left" /> {{ $desdeFicha ? __('Volver a la ficha') : __('Clientes') }}</a>
        </div>
    </div>

    <form wire:submit="guardar">
        <div class="stack" style="max-width:860px">
            <section class="card card-pad" data-test="cliente-datos">
                <div class="card-head"><div class="heading"><span class="heading-icon"><x-icon name="user" /></span>{{ __('Datos del cliente') }}</div></div>
                <div class="fields">
                    <x-campo etiqueta="Nombre o razón social *" campo="clienteNombre" style="grid-column:1/-1">
                        <input id="clienteNombre" class="input" type="text" maxlength="150" wire:model="clienteNombre" required autofocus>
                    </x-campo>
                    <x-campo etiqueta="CI / NIT" campo="clienteDocumento">
                        <input id="clienteDocumento" class="input" type="text" maxlength="30" wire:model="clienteDocumento">
                    </x-campo>
                    <x-campo etiqueta="Teléfono" campo="clienteTelefono">
                        <input id="clienteTelefono" class="input" type="tel" maxlength="40" wire:model="clienteTelefono">
                    </x-campo>
                    <x-campo etiqueta="Correo" campo="clienteCorreo" style="grid-column:1/-1">
                        <input id="clienteCorreo" class="input" type="email" maxlength="150" wire:model="clienteCorreo">
                    </x-campo>
                </div>
            </section>

            <section class="card card-pad" data-test="cliente-ubicacion">
                <div class="card-head"><div><div class="heading">{{ __('Categoría y ubicación') }}</div><p class="subtle" style="margin:9px 0 0">{{ __('Opcional. La categoría es informativa: no cambia los precios.') }}</p></div></div>
                @include('livewire.contactos.partials.campos-mas-datos-cliente')
            </section>

            <div class="product-form-actions producto-form-final">
                <a class="btn ghost" href="{{ $volver }}">{{ __('Cancelar') }}</a>
                <button class="btn primary" type="submit" wire:loading.attr="disabled" wire:target="guardar"><x-icon name="check" /> {{ __('Guardar') }}</button>
            </div>
        </div>
    </form>
</div>
