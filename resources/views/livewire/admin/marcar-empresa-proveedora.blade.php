<div>
    @if ($empresa)
        @if ($recienMarcada)
            <x-modal :titulo="__(':empresa ya es Cyclone', ['empresa' => $empresa->nombre])" cerrar="cerrar"
                descripcion="Desde ahora el catálogo de las distribuidoras sale de sus productos. El cambio se ve en la próxima actualización.">
                @if ($resultado)
                    <div class="notice"><x-icon name="info" /><div><p>{{ $resultado }}</p></div></div>
                @endif
                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="cerrar">{{ __('Cerrar') }}</button>
                    @unless ($resultado)
                        <button type="button" class="btn primary" wire:click="actualizarCatalogo" wire:loading.attr="disabled" wire:target="actualizarCatalogo">
                            <x-icon name="history" /> {{ __('Actualizar el catálogo ahora') }}
                        </button>
                    @endunless
                </div>
            </x-modal>
        @elseif ($esCyclone)
            <x-modal :titulo="__('Desmarcar :empresa como Cyclone', ['empresa' => $empresa->nombre])" cerrar="cerrar"
                descripcion="El catálogo de las distribuidoras vuelve a salir de la API del sistema anterior. No se borra ningún producto ni enlace.">
                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="cerrar">{{ __('Cancelar') }}</button>
                    <button type="button" class="btn primary" wire:click="desmarcar" wire:loading.attr="disabled">{{ __('Desmarcar') }}</button>
                </div>
            </x-modal>
        @else
            <x-modal :titulo="__('Marcar :empresa como Cyclone', ['empresa' => $empresa->nombre])" cerrar="cerrar"
                descripcion="El catálogo de las distribuidoras saldrá de los productos activos de esta empresa, y no de la API. Solo viajan nombre, código, presentación, línea, descripción y foto: nunca precios, costos ni stock.">
                <div class="notice"><x-icon name="info" /><div><p>{{ __('Hazlo después de migrar a Cyclone desde su sistema anterior. Así sus productos conservan el código que ya tienen las distribuidoras y no se duplican.') }}</p></div></div>
                @error('empresa')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                <div class="modal-actions">
                    <button type="button" class="btn ghost" wire:click="cerrar">{{ __('Cancelar') }}</button>
                    <button type="button" class="btn primary" wire:click="marcar" wire:loading.attr="disabled"><x-icon name="check" /> {{ __('Marcar como Cyclone') }}</button>
                </div>
            </x-modal>
        @endif
    @endif
</div>
